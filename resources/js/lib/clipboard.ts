/**
 * Copia texto para a área de transferência (R-52).
 *
 * A API moderna (navigator.clipboard) só funciona em HTTPS ou localhost. Numa rede
 * interna acessada por http://IP ela não existe, então usamos o método antigo:
 * um <textarea> escondido + document.execCommand('copy').
 */
export async function copyText(text: string): Promise<boolean> {
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch {
            // Sem permissão: tenta o método antigo abaixo.
        }
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();

    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        document.body.removeChild(textarea);
    }
}
