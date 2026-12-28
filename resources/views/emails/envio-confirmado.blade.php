@php
    /**
     * @var string $protocolo
     * @var string $enviadoEm
     * @var string $mesReferencia
     * @var string $razaoSocial
     * @var string $cnpj
     * @var list<array{numero: string, valor: string, arquivos: list<array{nome: string, tamanho: string}>}> $notas
     * @var string $total
     * @var string $banco
     * @var string $agencia
     * @var string $tipoConta
     * @var string $conta
     * @var string $tipoPix
     * @var string $pix
     * @var string $link
     * @var string $appNome
     */
    $celula = 'padding:8px 12px;border-bottom:1px solid #e4e4e7;vertical-align:top;';
    $rotulo = 'padding:4px 12px 4px 0;color:#71717a;white-space:nowrap;vertical-align:top;';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Envio recebido · {{ $protocolo }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;font-size:15px;line-height:1.5;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;background:#ffffff;border:1px solid #e4e4e7;border-radius:8px;">
<tr><td style="padding:24px;">
    <h1 style="margin:0 0 8px;font-size:22px;">Recebemos o seu faturamento</h1>
    <p style="margin:0 0 16px;">O envio foi registrado. Guarde o número do protocolo:</p>
    <p style="margin:0 0 24px;font-family:'Courier New',Courier,monospace;font-size:24px;font-weight:bold;letter-spacing:2px;">{{ $protocolo }}</p>

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr><td style="{{ $rotulo }}">Enviado em</td><td>{{ $enviadoEm }}</td></tr>
        <tr><td style="{{ $rotulo }}">Mês de referência</td><td>{{ $mesReferencia }}</td></tr>
        <tr><td style="{{ $rotulo }}">Razão social</td><td>{{ $razaoSocial }}</td></tr>
        <tr><td style="{{ $rotulo }}">CNPJ</td><td>{{ $cnpj }}</td></tr>
    </table>

    <h2 style="margin:0 0 8px;font-size:17px;">Notas fiscais</h2>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border-collapse:collapse;font-size:14px;">
        <thead>
            <tr>
                <th align="left" style="{{ $celula }}color:#71717a;font-weight:normal;">NF</th>
                <th align="left" style="{{ $celula }}color:#71717a;font-weight:normal;">Arquivos</th>
                <th align="right" style="{{ $celula }}color:#71717a;font-weight:normal;">Valor</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($notas as $nota)
                <tr>
                    <td style="{{ $celula }}font-family:'Courier New',Courier,monospace;">{{ $nota['numero'] }}</td>
                    <td style="{{ $celula }}">
                        @foreach ($nota['arquivos'] as $arquivo)
                            <div style="word-break:break-all;">{{ $arquivo['nome'] }} <span style="color:#71717a;">({{ $arquivo['tamanho'] }})</span></div>
                        @endforeach
                    </td>
                    <td align="right" style="{{ $celula }}white-space:nowrap;">{{ $nota['valor'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="2" align="right" style="padding:8px 12px;">Total</th>
                <td align="right" style="padding:8px 12px;font-weight:bold;white-space:nowrap;">{{ $total }}</td>
            </tr>
        </tfoot>
    </table>

    <h2 style="margin:0 0 8px;font-size:17px;">Dados para pagamento</h2>
    <p style="margin:0 0 8px;color:#71717a;font-size:13px;">Por segurança, parte dos dados está escondida.</p>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr><td style="{{ $rotulo }}">Banco</td><td>{{ $banco }}</td></tr>
        <tr><td style="{{ $rotulo }}">Agência</td><td>{{ $agencia }}</td></tr>
        <tr><td style="{{ $rotulo }}">Tipo de conta</td><td>{{ $tipoConta }}</td></tr>
        <tr><td style="{{ $rotulo }}">Conta</td><td>{{ $conta }}</td></tr>
        <tr><td style="{{ $rotulo }}">Chave Pix ({{ $tipoPix }})</td><td>{{ $pix }}</td></tr>
    </table>

    <p style="margin:0 0 16px;"><a href="{{ $link }}" style="color:#18181b;">Ver o envio no portal</a></p>
    <p style="margin:0;color:#71717a;font-size:13px;">Se algum dado estiver errado, fale com a VISIA. Não responda a este e-mail: esta caixa não é lida.</p>
</td></tr>
</table>
<p style="margin:16px 0 0;color:#a1a1aa;font-size:12px;">{{ $appNome }}</p>
</td></tr>
</table>
</body>
</html>
