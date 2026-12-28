<?php

namespace App\Livewire\Fornecedor;

use App\Models\Company;
use App\Models\User;
use App\Rules\PdfValido;
use App\Services\Envios\NotaDoEnvio;
use App\Services\Envios\RegistroDeEnvios;
use App\Support\Dinheiro;
use App\Support\NumeroNota;
use App\Support\TextoVersionado;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Novo envio de faturamento: mês de referência e 1 a 5 NFs, cada uma com
 * número, valor e PDFs. Passa por uma tela de resumo antes de gravar.
 */
class NovoEnvio extends Component
{
    use WithFileUploads;

    /** Mês de referência no formato do <input type="month">: AAAA-MM. */
    public string $mes = '';

    /**
     * Cada NF: numero, valor (texto com máscara) e arquivos. Vem do navegador:
     * só é confiável depois de validar().
     *
     * @var array<int, array<string, mixed>>
     */
    public array $notas = [];

    /** Token de idempotência (A6): gerado ao abrir o formulário. */
    #[Locked]
    public string $token = '';

    /** "formulario" ou "resumo". */
    #[Locked]
    public string $etapa = 'formulario';

    public function mount(): void
    {
        $this->token = (string) Str::uuid();
        $this->notas = [self::notaVazia()];
    }

    public function adicionarNota(): void
    {
        if (count($this->notas) < self::maxNotas()) {
            $this->notas[] = self::notaVazia();
        }
    }

    public function removerNota(int $indice): void
    {
        if (count($this->notas) > 1 && isset($this->notas[$indice])) {
            unset($this->notas[$indice]);
            $this->notas = array_values($this->notas);
            $this->resetValidation();
        }
    }

    public function removerArquivo(int $nota, int $arquivo): void
    {
        $arquivos = $this->notas[$nota]['arquivos'] ?? null;

        if (is_array($arquivos) && isset($arquivos[$arquivo])) {
            unset($arquivos[$arquivo]);
            $this->notas[$nota]['arquivos'] = array_values($arquivos);
        }
    }

    /**
     * Valida e mostra o resumo.
     */
    public function revisar(): void
    {
        $this->validar();
        $this->etapa = 'resumo';
    }

    public function voltar(): void
    {
        $this->etapa = 'formulario';
    }

    /**
     * Grava o envio e leva à tela de sucesso.
     */
    public function confirmar(RegistroDeEnvios $registro): void
    {
        // Só grava a partir do resumo: um cliente forjado não pula a revisão.
        if ($this->etapa !== 'resumo') {
            throw ValidationException::withMessages([
                'envio' => 'Revise os dados no resumo antes de confirmar o envio.',
            ]);
        }

        $notas = $this->validar();
        $user = $this->usuario();

        $chave = 'envios:'.$user->id;
        if (RateLimiter::tooManyAttempts($chave, self::enviosPorHora())) {
            $minutos = (int) ceil(RateLimiter::availableIn($chave) / 60);
            $this->etapa = 'formulario';

            throw ValidationException::withMessages([
                'envio' => "Você fez muitos envios na última hora. Tente de novo em {$minutos} min.",
            ]);
        }
        RateLimiter::hit($chave, 3600);

        try {
            $envio = $registro->registrar($user, $this->empresa(), $this->mesReferencia(), $notas, $this->token);
        } catch (Throwable $erro) {
            report($erro);

            throw ValidationException::withMessages([
                'envio' => 'Não foi possível concluir o envio agora e nada foi gravado. Tente de novo em instantes.',
            ]);
        }

        session()->flash('envio_concluido', $envio->protocol);

        $this->redirectRoute('fornecedor.envios.show', ['submission' => $envio->uuid]);
    }

    public function render(RegistroDeEnvios $registro): View
    {
        $empresa = $this->empresa();
        $dados = [
            'empresa' => $empresa,
            'declaracao' => TextoVersionado::declaracaoTitularidade(),
            'maxNotas' => self::maxNotas(),
            'maxPdfs' => (int) config('faturamento.max_pdfs_por_envio'),
            'maxMb' => (int) config('faturamento.max_mb_por_pdf'),
            'mesMaximo' => now()->format('Y-m'),
            'totalArquivos' => $this->totalArquivos(),
        ];

        if ($this->etapa === 'resumo') {
            $mes = $this->mesReferencia();
            $centavos = array_map(fn (array $nota) => (int) Dinheiro::deTexto($nota['valor'] ?? null), $this->notas);

            $dados += [
                'mesRotulo' => $mes->locale('pt_BR')->translatedFormat('F \d\e Y'),
                'valores' => array_map(Dinheiro::formatar(...), $centavos),
                'total' => Dinheiro::formatar(array_sum($centavos)),
                'avisoMesmoMes' => $registro->haEnvioNoMes($empresa, $mes),
                'numerosJaEnviados' => $registro->numerosJaEnviados($empresa, array_map(self::numero(...), array_values($this->notas))),
            ];
        }

        return view('livewire.fornecedor.novo-envio', $dados);
    }

    /**
     * @return list<NotaDoEnvio>
     */
    private function validar(): array
    {
        foreach ($this->notas as $i => $nota) {
            if (is_string($nota['numero'] ?? null)) {
                $this->notas[$i]['numero'] = NumeroNota::limpar($nota['numero']);
            }
        }

        try {
            $this->withValidator(function (Validator $validator): void {
                $validator->after(fn (Validator $v) => $this->validarConjunto($v));
            })->validate(
                [
                    'mes' => ['required', 'string', $this->regraMes()],
                    'notas' => ['required', 'array', 'min:1', 'max:'.self::maxNotas()],
                    'notas.*.numero' => ['required', 'string', 'max:'.NumeroNota::TAMANHO_MAXIMO, 'regex:'.NumeroNota::PADRAO],
                    'notas.*.valor' => ['required', $this->regraValor()],
                    'notas.*.arquivos' => ['required', 'array', 'min:1'],
                    'notas.*.arquivos.*' => [new PdfValido],
                ],
                [
                    'mes.required' => 'Informe o mês de referência do envio.',
                    'notas.required' => 'Inclua pelo menos 1 NF.',
                    'notas.min' => 'Inclua pelo menos 1 NF.',
                    'notas.max' => 'Cada envio pode ter no máximo '.self::maxNotas().' NFs.',
                    'notas.*.numero.required' => 'Informe o número da NF :position.',
                    'notas.*.numero.max' => 'O número da NF :position pode ter no máximo '.NumeroNota::TAMANHO_MAXIMO.' caracteres.',
                    'notas.*.numero.regex' => 'O número da NF :position só pode ter letras, números, espaço e os sinais - . /',
                    'notas.*.valor.required' => 'Informe o valor da NF :position.',
                    'notas.*.arquivos.required' => 'Anexe pelo menos 1 PDF à NF :position.',
                    'notas.*.arquivos.min' => 'Anexe pelo menos 1 PDF à NF :position.',
                ],
            );
        } catch (ValidationException $erro) {
            $this->etapa = 'formulario';

            throw $erro;
        }

        return array_map(fn (array $nota) => new NotaDoEnvio(
            numero: self::numero($nota),
            centavos: (int) Dinheiro::deTexto($nota['valor'] ?? null),
            arquivos: self::arquivos($nota),
        ), array_values($this->notas));
    }

    /**
     * Regras que olham o envio inteiro: número repetido e total de PDFs.
     */
    private function validarConjunto(Validator $validator): void
    {
        $vistos = [];
        foreach ($this->notas as $i => $nota) {
            $numero = self::numero($nota);
            $chave = NumeroNota::normalizar($numero);
            if ($chave === '') {
                continue;
            }

            if (isset($vistos[$chave])) {
                $validator->errors()->add(
                    "notas.{$i}.numero",
                    'O número "'.NumeroNota::limpar($numero).'" está repetido neste envio (NF '.($vistos[$chave] + 1).' e NF '.($i + 1).').',
                );
            } else {
                $vistos[$chave] = $i;
            }
        }

        $maxPdfs = (int) config('faturamento.max_pdfs_por_envio');
        $total = $this->totalArquivos();

        if ($total === 0) {
            $validator->errors()->add('arquivos', 'Anexe pelo menos 1 PDF ao envio.');
        } elseif ($total > $maxPdfs) {
            $validator->errors()->add('arquivos', "Cada envio pode ter no máximo {$maxPdfs} PDFs no total; este tem {$total}. Remova ".($total - $maxPdfs).'.');
        }
    }

    private function regraMes(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falhar): void {
            $mes = self::paraMes($valor);

            if ($mes === null) {
                $falhar('Informe o mês de referência no formato mês/ano.');
            } elseif ($mes->greaterThan(now()->startOfMonth())) {
                $falhar('O mês de referência não pode ser um mês futuro.');
            }
        };
    }

    private function regraValor(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falhar): void {
            $posicao = ((int) explode('.', $atributo)[1]) + 1;
            $centavos = Dinheiro::deTexto($valor);

            if ($centavos === null) {
                $falhar("O valor da NF {$posicao} não é válido. Use o formato 1.234,56.");
            } elseif ($centavos <= 0) {
                $falhar("O valor da NF {$posicao} precisa ser maior que zero.");
            } elseif ($centavos > Dinheiro::MAXIMO_CENTAVOS) {
                $falhar("O valor da NF {$posicao} é maior que o permitido.");
            }
        };
    }

    private static function paraMes(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $valor, $m) !== 1 || (int) $m[1] < 2000) {
            return null;
        }

        return Carbon::create((int) $m[1], (int) $m[2], 1)?->startOfDay();
    }

    private function mesReferencia(): Carbon
    {
        return self::paraMes($this->mes) ?? now()->startOfMonth();
    }

    private function totalArquivos(): int
    {
        return array_sum(array_map(fn (array $nota) => count(self::arquivos($nota)), $this->notas));
    }

    private function usuario(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function empresa(): Company
    {
        return $this->usuario()->company ?? abort(403);
    }

    private static function maxNotas(): int
    {
        return (int) config('faturamento.max_nfs_por_envio');
    }

    private static function enviosPorHora(): int
    {
        return (int) config('faturamento.envios_por_hora');
    }

    /**
     * @param  array<string, mixed>  $nota
     */
    private static function numero(array $nota): string
    {
        return is_string($nota['numero'] ?? null) ? NumeroNota::limpar($nota['numero']) : '';
    }

    /**
     * @param  array<string, mixed>  $nota
     * @return list<UploadedFile>
     */
    private static function arquivos(array $nota): array
    {
        $arquivos = $nota['arquivos'] ?? [];

        return is_array($arquivos)
            ? array_values(array_filter($arquivos, fn ($arquivo) => $arquivo instanceof UploadedFile))
            : [];
    }

    /**
     * @return array{numero: string, valor: string, arquivos: list<UploadedFile>}
     */
    private static function notaVazia(): array
    {
        return ['numero' => '', 'valor' => '', 'arquivos' => []];
    }
}
