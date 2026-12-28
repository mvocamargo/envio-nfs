Recebemos o seu faturamento

Protocolo: {!! $protocolo !!}
Enviado em: {!! $enviadoEm !!}
Mês de referência: {!! $mesReferencia !!}
Razão social: {!! $razaoSocial !!}
CNPJ: {!! $cnpj !!}

NOTAS FISCAIS
@foreach ($notas as $nota)
- NF {!! $nota['numero'] !!}: {!! $nota['valor'] !!}
@foreach ($nota['arquivos'] as $arquivo)
    {!! $arquivo['nome'] !!} ({!! $arquivo['tamanho'] !!})
@endforeach
@endforeach
Total: {!! $total !!}

DADOS PARA PAGAMENTO (parcialmente escondidos)
Banco: {!! $banco !!}
Agência: {!! $agencia !!}
Tipo de conta: {!! $tipoConta !!}
Conta: {!! $conta !!}
Chave Pix ({!! $tipoPix !!}): {!! $pix !!}

Ver o envio no portal: {!! $link !!}

Se algum dado estiver errado, fale com a VISIA. Não responda a este e-mail: esta caixa não é lida.

{!! $appNome !!}
