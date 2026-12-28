<?php

namespace App\Services\Envios;

use App\Facades\Audit;
use App\Jobs\EnviarConfirmacaoDoEnvio;
use App\Models\Company;
use App\Models\Submission;
use App\Models\SubmissionInvoice;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\NumeroNota;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Grava um envio de faturamento de forma atômica (A5):
 *
 * 1. sobe os PDFs para `{prefixo}/{ano}/{mes}/{uuid}/{arquivo-uuid}.pdf`;
 * 2. grava envio, NFs e arquivos numa transação;
 * 3. se qualquer passo falhar, apaga os objetos já enviados (compensação),
 *    e nada fica pela metade.
 *
 * O mesmo token de idempotência do mesmo fornecedor devolve o envio que já
 * existe, sem gravar outro (A6) nem mandar outro e-mail.
 *
 * Depois do commit, o e-mail de confirmação vai para a fila (T4).
 */
class RegistroDeEnvios
{
    /** Alfabeto do protocolo: sem 0/O, 1/I/L e U, para ler e ditar sem confusão. */
    private const ALFABETO_PROTOCOLO = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    /**
     * @param  list<NotaDoEnvio>  $notas
     */
    public function registrar(User $user, Company $empresa, Carbon $mesReferencia, array $notas, string $token): Submission
    {
        $existente = $this->doToken($user, $token);
        if ($existente !== null) {
            return $existente;
        }

        $mesReferencia = $mesReferencia->copy()->startOfMonth()->startOfDay();
        $uuid = (string) Str::uuid();
        $disco = (string) config('faturamento.armazenamento.disco');
        $storage = Storage::disk($disco);
        $pasta = sprintf('%s/%s/%s/%s', config('faturamento.armazenamento.prefixo'), $mesReferencia->format('Y'), $mesReferencia->format('m'), $uuid);

        /** @var list<string> $enviados */
        $enviados = [];

        try {
            $arquivosPorNota = [];
            foreach ($notas as $n => $nota) {
                foreach ($nota->arquivos as $a => $arquivo) {
                    $gravado = $this->subir($storage, $pasta, $arquivo);
                    $enviados[] = $gravado['path'];
                    $arquivosPorNota[$n][$a] = $gravado + ['disk' => $disco];
                }
            }

            $envio = DB::transaction(fn (): Submission => $this->gravar(
                $user, $empresa, $mesReferencia, $notas, $token, $uuid, $arquivosPorNota,
            ));
        } catch (Throwable $erro) {
            $this->compensar($storage, $enviados, $uuid, $erro);

            // Duas confirmações simultâneas com o mesmo token: vale a primeira.
            if ($erro instanceof UniqueConstraintViolationException && ($existente = $this->doToken($user, $token)) !== null) {
                return $existente;
            }

            throw $erro;
        }

        // Fora do try: o envio já está gravado e nada do e-mail pode apagar
        // os PDFs nem fazer o envio parecer falho.
        $this->agendarEmail($envio);

        return $envio;
    }

    /**
     * Põe o e-mail de confirmação na fila (T4). O job só entra na fila
     * depois do commit (`afterCommit`), inclusive se este serviço for chamado
     * dentro de outra transação. Uma falha aqui (fila fora do ar, ou o
     * próprio envio do e-mail numa fila `sync`) só é registrada: o envio
     * continua válido e o e-mail pode ser reenviado pelo painel (T5c).
     */
    private function agendarEmail(Submission $envio): void
    {
        try {
            Bus::dispatch(new EnviarConfirmacaoDoEnvio($envio));
        } catch (Throwable $erro) {
            report($erro);
        }
    }

    /**
     * Já há envio da empresa para esse mês de referência? (P4)
     */
    public function haEnvioNoMes(Company $empresa, Carbon $mesReferencia): bool
    {
        return Submission::query()
            ->where('company_id', $empresa->id)
            ->whereDate('reference_month', $mesReferencia->copy()->startOfMonth()->toDateString())
            ->exists();
    }

    /**
     * Números de NF (como o fornecedor digitou agora) que a empresa já enviou
     * antes, sem diferenciar maiúsculas e espaços (A15).
     *
     * @param  list<string>  $numeros
     * @return list<string>
     */
    public function numerosJaEnviados(Company $empresa, array $numeros): array
    {
        $porChave = [];
        foreach ($numeros as $numero) {
            $porChave[NumeroNota::normalizar($numero)] = NumeroNota::limpar($numero);
        }

        if ($porChave === []) {
            return [];
        }

        $repetidas = SubmissionInvoice::query()
            ->whereIn('number_normalized', array_map('strval', array_keys($porChave)))
            ->whereHas('submission', fn ($q) => $q->where('company_id', $empresa->id))
            ->distinct()
            ->pluck('number_normalized')
            ->all();

        return array_values(array_map(fn ($chave) => $porChave[$chave], array_filter(
            array_keys($porChave),
            fn ($chave) => in_array((string) $chave, $repetidas, true),
        )));
    }

    /**
     * Cópia dos dados da empresa no momento do envio (A4). Fica criptografada
     * no envio e não muda se a empresa mudar depois.
     *
     * @return array<string, mixed>
     */
    public static function snapshot(Company $empresa): array
    {
        return [
            'company_id' => $empresa->id,
            'cnpj' => $empresa->cnpj,
            'legal_name' => $empresa->legal_name,
            'trade_name' => $empresa->trade_name,
            'bank_code' => $empresa->bank_code,
            'bank_ispb' => $empresa->bank_ispb,
            'bank_name' => $empresa->bank_name,
            'agency' => $empresa->agency,
            'account' => $empresa->account,
            'account_type' => $empresa->account_type->value,
            'pix_key_type' => $empresa->pix_key_type->value,
            'pix_key' => $empresa->pix_key,
            'bank_holder_declared_at' => $empresa->bank_holder_declared_at?->toIso8601String(),
            'bank_holder_declaration_version' => $empresa->bank_holder_declaration_version,
            'captured_at' => now()->toIso8601String(),
        ];
    }

    private function doToken(User $user, string $token): ?Submission
    {
        // Inclui os excluídos pelo painel (soft delete, T5c): o token continua
        // ocupado na unique (user_id, idempotency_key), e reenviar o mesmo
        // formulário não pode virar um 500.
        return Submission::query()
            ->withTrashed()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $token)
            ->first();
    }

    /**
     * @param  list<NotaDoEnvio>  $notas
     * @param  array<int, array<int, array{path: string, size: int, sha256: string, s3_version_id: string|null, uuid: string, original_name: string, disk: string}>>  $arquivosPorNota
     */
    private function gravar(User $user, Company $empresa, Carbon $mesReferencia, array $notas, string $token, string $uuid, array $arquivosPorNota): Submission
    {
        $total = array_sum(array_map(fn (NotaDoEnvio $nota) => $nota->centavos, $notas));
        $request = request();

        $envio = Submission::query()->create([
            'uuid' => $uuid,
            'user_id' => $user->id,
            'company_id' => $empresa->id,
            'protocol' => $this->novoProtocolo(),
            'reference_month' => $mesReferencia->toDateString(),
            'total_amount' => Dinheiro::decimal($total),
            'company_snapshot' => self::snapshot($empresa),
            'idempotency_key' => $token,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() === null ? null : Str::limit($request->userAgent(), 509),
        ]);

        foreach ($notas as $n => $nota) {
            $nf = $envio->invoices()->create([
                'position' => $n + 1,
                'number' => NumeroNota::limpar($nota->numero),
                'number_normalized' => NumeroNota::normalizar($nota->numero),
                'amount' => Dinheiro::decimal($nota->centavos),
            ]);

            foreach ($arquivosPorNota[$n] ?? [] as $a => $arquivo) {
                $nf->files()->create([
                    ...$arquivo,
                    'submission_id' => $envio->id,
                    'position' => $a + 1,
                    'mime_type' => 'application/pdf',
                ]);
            }
        }

        Audit::log('submission.created', $envio, [
            'protocol' => $envio->protocol,
            'reference_month' => $mesReferencia->format('Y-m'),
            'invoices' => count($notas),
            'files' => array_sum(array_map(fn (NotaDoEnvio $nota) => count($nota->arquivos), $notas)),
            'total_amount' => $envio->total_amount,
        ], $user);

        return $envio;
    }

    /**
     * Sobe um PDF e devolve os metadados do arquivo gravado.
     *
     * @return array{path: string, size: int, sha256: string, s3_version_id: string|null, uuid: string, original_name: string}
     */
    private function subir(Filesystem $storage, string $pasta, UploadedFile $arquivo): array
    {
        $uuid = (string) Str::uuid();
        $path = "{$pasta}/{$uuid}.pdf";

        $sha256 = $this->sha256($arquivo);

        $stream = $this->abrir($arquivo);
        try {
            $ok = $storage->writeStream($path, $stream, ['mimetype' => 'application/pdf']);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($ok === false) {
            throw new RuntimeException("Falha ao gravar o PDF em {$path}.");
        }

        return [
            'uuid' => $uuid,
            'path' => $path,
            'original_name' => Str::limit($arquivo->getClientOriginalName(), 250, ''),
            'size' => (int) $arquivo->getSize(),
            'sha256' => $sha256,
            's3_version_id' => $this->versaoS3($storage, $path),
        ];
    }

    private function sha256(UploadedFile $arquivo): string
    {
        $stream = $this->abrir($arquivo);
        try {
            $contexto = hash_init('sha256');
            hash_update_stream($contexto, $stream);

            return hash_final($contexto);
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return resource
     */
    private function abrir(UploadedFile $arquivo)
    {
        $stream = method_exists($arquivo, 'readStream')
            ? $arquivo->readStream()
            : fopen($arquivo->getRealPath(), 'rb');

        if (! is_resource($stream)) {
            throw new RuntimeException('Não foi possível ler o PDF enviado.');
        }

        return $stream;
    }

    /**
     * VersionId do objeto no S3 (o bucket tem versionamento). Null em outros
     * discos ou se a consulta falhar: não impede o envio.
     */
    private function versaoS3(Filesystem $storage, string $path): ?string
    {
        if (! $storage instanceof AwsS3V3Adapter) {
            return null;
        }

        try {
            $resultado = $storage->getClient()->headObject([
                'Bucket' => $storage->getConfig()['bucket'],
                'Key' => $storage->path($path),
            ]);

            $versao = $resultado->get('VersionId');

            return is_string($versao) && $versao !== 'null' ? $versao : null;
        } catch (Throwable $erro) {
            Log::warning('Não foi possível ler o VersionId do PDF no S3.', ['path' => $path, 'erro' => $erro->getMessage()]);

            return null;
        }
    }

    /**
     * Apaga os objetos já enviados de um envio que não foi gravado.
     *
     * @param  list<string>  $enviados
     */
    private function compensar(Filesystem $storage, array $enviados, string $uuid, Throwable $erro): void
    {
        Log::warning('Envio de faturamento não gravado; removendo PDFs já enviados.', [
            'uuid' => $uuid,
            'objetos' => count($enviados),
            'erro' => $erro::class.': '.$erro->getMessage(),
        ]);

        foreach ($enviados as $path) {
            try {
                $storage->delete($path);
            } catch (Throwable $falha) {
                // Fica para o comando de órfãos (faturamento:orfaos).
                Log::error('Não foi possível remover o PDF de um envio não gravado.', ['path' => $path, 'erro' => $falha->getMessage()]);
            }
        }
    }

    /**
     * Protocolo legível (A4): AAAAMMDD-XXXXXX, com a data do envio.
     */
    private function novoProtocolo(): string
    {
        do {
            $sufixo = '';
            for ($i = 0; $i < 6; $i++) {
                $sufixo .= self::ALFABETO_PROTOCOLO[random_int(0, strlen(self::ALFABETO_PROTOCOLO) - 1)];
            }
            $protocolo = now()->format('Ymd').'-'.$sufixo;
        } while (Submission::query()->where('protocol', $protocolo)->exists());

        return $protocolo;
    }
}
