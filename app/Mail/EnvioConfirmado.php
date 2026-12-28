<?php

namespace App\Mail;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Jobs\EnviarConfirmacaoDoEnvio;
use App\Models\Submission;
use App\Support\Cnpj;
use App\Support\Mascara;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmação do envio de faturamento para o fornecedor (CA3).
 *
 * Os dados da empresa vêm da cópia gravada no envio (`company_snapshot`), e
 * não do cadastro atual. Agência, conta e chave Pix vão mascaradas. Só o
 * fornecedor recebe: nada vai para o financeiro (P6).
 *
 * Não é enviada direto: quem a envia, em fila e depois do commit, é o job
 * {@see EnviarConfirmacaoDoEnvio}.
 */
class EnvioConfirmado extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Submission $envio)
    {
        $this->locale('pt_BR');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) config('mail.from.name')),
            subject: "Recebemos o seu faturamento · protocolo {$this->envio->protocol}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.envio-confirmado',
            text: 'emails.envio-confirmado-texto',
            with: $this->dados(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function dados(): array
    {
        $envio = $this->envio->loadMissing('invoices.files');
        /** @var array<string, mixed> $empresa */
        $empresa = $envio->company_snapshot;
        $texto = fn (string $campo): string => is_scalar($empresa[$campo] ?? null) ? (string) $empresa[$campo] : '';

        $tipoConta = AccountType::tryFrom($texto('account_type'));
        $tipoPix = PixKeyType::tryFrom($texto('pix_key_type'));

        return [
            'protocolo' => $envio->protocol,
            'enviadoEm' => $envio->created_at?->timezone((string) config('app.timezone'))->format('d/m/Y \à\s H:i'),
            'mesReferencia' => $envio->mesReferenciaRotulo(),
            'razaoSocial' => $texto('legal_name'),
            'cnpj' => Cnpj::formatar($texto('cnpj')),
            'notas' => $envio->invoices->map(fn ($nf) => [
                'numero' => $nf->number,
                'valor' => $nf->valorFormatado(),
                'arquivos' => $nf->files->map(fn ($arquivo) => [
                    'nome' => $arquivo->original_name,
                    'tamanho' => $arquivo->tamanhoFormatado(),
                ])->all(),
            ])->all(),
            'total' => $envio->totalFormatado(),
            'banco' => $texto('bank_code') === '' ? $texto('bank_name') : $texto('bank_code').' · '.$texto('bank_name'),
            'agencia' => Mascara::agencia($texto('agency')),
            'tipoConta' => $tipoConta?->rotulo() ?? '',
            'conta' => Mascara::conta($texto('account')),
            'tipoPix' => $tipoPix?->rotulo() ?? '',
            'pix' => $tipoPix === null ? Mascara::curta($texto('pix_key')) : Mascara::pix($tipoPix, $texto('pix_key')),
            'link' => route('fornecedor.envios.show', ['submission' => $envio->uuid]),
            'appNome' => (string) config('app.name'),
        ];
    }
}
