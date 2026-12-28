/**
 * Máscara de CNPJ que aceita o CNPJ alfanumérico (A1): as 12 primeiras
 * posições podem ter letras e os 2 dígitos verificadores são números.
 * Formato: 12.ABC.345/01DE-35. O servidor tira a máscara antes de validar.
 */
export function mascararCnpj(valor) {
    const limpo = valor.toUpperCase().replace(/[^0-9A-Z]/g, '');
    const base = limpo.slice(0, 12);
    const dv = limpo.slice(12).replace(/\D/g, '').slice(0, 2);
    const c = base + dv;

    let saida = c.slice(0, 2);
    if (c.length > 2) saida += '.' + c.slice(2, 5);
    if (c.length > 5) saida += '.' + c.slice(5, 8);
    if (c.length > 8) saida += '/' + c.slice(8, 12);
    if (c.length > 12) saida += '-' + c.slice(12, 14);

    return saida;
}

document.querySelectorAll('[data-mascara="cnpj"]').forEach((campo) => {
    campo.addEventListener('input', () => {
        campo.value = mascararCnpj(campo.value);
    });
});

// Exemplo da chave Pix conforme o tipo escolhido.
document.querySelectorAll('[data-pix-tipo]').forEach((tipo) => {
    const chave = tipo.form?.querySelector('[data-pix-chave]');
    if (!chave) return;

    const atualizar = () => {
        const opcao = tipo.selectedOptions[0];
        chave.placeholder = opcao?.dataset.exemplo ?? '';
        chave.inputMode = { cpf: 'numeric', telefone: 'tel', email: 'email' }[tipo.value] ?? 'text';
    };

    tipo.addEventListener('change', atualizar);
    atualizar();
});
