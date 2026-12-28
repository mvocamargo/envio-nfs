<?php

namespace App\Services\Envios;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Models\Submission;
use App\Models\SubmissionInvoice;
use App\Support\Cnpj;
use App\Support\Dinheiro;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Options as OpcoesCsv;
use OpenSpout\Writer\CSV\Writer as WriterCsv;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as WriterXlsx;
use RuntimeException;

/**
 * Exportação dos envios (T5c, A14): uma linha por NF, com os dados da
 * empresa e os dados bancários do momento do envio (snapshot).
 *
 * Roda na própria requisição (volume pequeno, sem fila). O arquivo vai para
 * o disco privado e o `painel:limpar-exportacoes` apaga depois de 24 h.
 */
class ExportacaoDeEnvios
{
    public const FORMATOS = ['csv', 'xlsx'];

    public const COLUNAS = [
        'Protocolo',
        'Mês de referência',
        'Enviado em',
        'Razão social',
        'CNPJ',
        'Número da NF',
        'Valor (R$)',
        'Banco',
        'Agência',
        'Conta',
        'Tipo de conta',
        'Tipo de chave Pix',
        'Chave Pix',
    ];

    /** Índice da coluna de valor (número, não texto). */
    private const COLUNA_VALOR = 6;

    /**
     * @param  int  $tamanhoDoLote  envios lidos do banco por vez (configurável para o teste)
     */
    public function __construct(private readonly int $tamanhoDoLote = 100) {}

    /**
     * @param  Builder<Submission>  $envios  consulta já filtrada (lista do painel)
     */
    public function gerar(Builder $envios, string $formato): ArquivoExportado
    {
        if (! in_array($formato, self::FORMATOS, true)) {
            throw new InvalidArgumentException("Formato de exportação desconhecido: {$formato}.");
        }

        $disco = (string) config('faturamento.exportacoes.disco');
        $nome = 'envios-'.now()->format('Y-m-d-His').'.'.$formato;
        $path = config('faturamento.exportacoes.pasta').'/'.Str::uuid().'.'.$formato;

        $tmp = tempnam(sys_get_temp_dir(), 'exp');
        if ($tmp === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário da exportação.');
        }

        try {
            $writer = $this->writer($formato);
            $writer->openToFile($tmp);
            $writer->addRow(Row::fromValues(self::COLUNAS, (new Style)->setFontBold()));

            $totalNotas = 0;
            $totalEnvios = 0;
            foreach ($this->linhas($envios) as [$envio, $linha]) {
                $writer->addRow($this->row($linha, $formato));
                $totalNotas++;
                $totalEnvios = $envio;
            }
            $writer->close();

            $stream = fopen($tmp, 'rb');
            Storage::disk($disco)->put($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            @unlink($tmp);
        }

        return new ArquivoExportado($disco, $path, $nome, $formato, $totalNotas, $totalEnvios);
    }

    /**
     * Linhas da exportação, na ordem: mês de referência, protocolo, posição da NF.
     *
     * @param  Builder<Submission>  $envios
     * @return Generator<int, array{0: int, 1: list<string|float>}> [nº de envios até aqui, linha]
     */
    public function linhas(Builder $envios): Generator
    {
        // A consulta da tabela traz ordenação, contagens e colunas próprias;
        // aqui só os ids importam.
        $ids = (clone $envios)->reorder()->select('submissions.id');

        // lazy() pagina por OFFSET e respeita a ordenação; o id no fim deixa a
        // ordem total e estável entre os lotes. Não usar lazyById() aqui: ele
        // pagina por "id > último id" e, com outra ordenação na frente, repete
        // e pula envios quando o resultado passa de um lote.
        $contagem = 0;
        foreach (Submission::query()
            ->withTrashed()
            ->whereIn('id', $ids)
            ->with('invoices')
            ->orderBy('reference_month')
            ->orderBy('protocol')
            ->orderBy('id')
            ->lazy($this->tamanhoDoLote) as $envio) {
            $contagem++;
            foreach ($envio->invoices as $nota) {
                yield [$contagem, $this->linha($envio, $nota)];
            }
        }
    }

    /**
     * @return list<string|float>
     */
    public function linha(Submission $envio, SubmissionInvoice $nota): array
    {
        /** @var array<string, mixed> $s */
        $s = $envio->company_snapshot;

        $banco = trim(((string) ($s['bank_code'] ?? '')).' · '.((string) ($s['bank_name'] ?? '')), ' ·');

        return [
            $envio->protocol,
            $envio->reference_month->format('m/Y'),
            $envio->created_at?->format('d/m/Y H:i') ?? '',
            (string) ($s['legal_name'] ?? ''),
            Cnpj::formatar((string) ($s['cnpj'] ?? '')),
            $nota->number,
            Dinheiro::centavos($nota->amount) / 100,
            $banco,
            (string) ($s['agency'] ?? ''),
            (string) ($s['account'] ?? ''),
            AccountType::tryFrom((string) ($s['account_type'] ?? ''))?->rotulo() ?? '',
            PixKeyType::tryFrom((string) ($s['pix_key_type'] ?? ''))?->rotulo() ?? '',
            (string) ($s['pix_key'] ?? ''),
        ];
    }

    /**
     * Texto que começa com =, +, -, @, tab ou CR vira fórmula no Excel
     * (CSV injection). No CSV, ganha um apóstrofo na frente.
     */
    public static function semFormula(string $valor): string
    {
        return preg_match('/^[=+\-@\t\r]/', $valor) === 1 ? "'".$valor : $valor;
    }

    /**
     * @param  list<string|float>  $linha
     */
    private function row(array $linha, string $formato): Row
    {
        $celulas = [];
        foreach ($linha as $i => $valor) {
            if ($i === self::COLUNA_VALOR) {
                $valor = (float) $valor;
                $celulas[] = $formato === 'xlsx'
                    ? new Cell\NumericCell($valor, (new Style)->setFormat('#,##0.00'))
                    : new Cell\StringCell(number_format($valor, 2, ',', ''), null);

                continue;
            }

            // StringCell explícito: no XLSX, texto com "=" nunca vira fórmula.
            $texto = (string) $valor;
            $celulas[] = new Cell\StringCell($formato === 'csv' ? self::semFormula($texto) : $texto, null);
        }

        return new Row($celulas);
    }

    private function writer(string $formato): WriterInterface
    {
        if ($formato === 'xlsx') {
            return new WriterXlsx;
        }

        // Separador ";" e BOM: o Excel em português abre direto, com acentos.
        $opcoes = new OpcoesCsv;
        $opcoes->FIELD_DELIMITER = ';';
        $opcoes->SHOULD_ADD_BOM = true;

        return new WriterCsv($opcoes);
    }
}
