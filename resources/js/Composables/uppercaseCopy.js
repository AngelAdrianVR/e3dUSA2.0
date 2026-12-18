// La sección de facturación se muestra en mayúsculas con CSS, pero al copiar
// el portapapeles recibe el texto original. Este listener copia en mayúsculas.
let activeInstances = 0;

function uppercaseCopyHandler(event) {
    if (!event.clipboardData) return;

    const target = event.target;
    let text = '';

    if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) {
        const start = target.selectionStart ?? 0;
        const end = target.selectionEnd ?? 0;
        if (end > start) text = target.value.substring(start, end);
    } else {
        text = window.getSelection()?.toString() || '';
    }

    if (!text.trim()) return;

    event.clipboardData.setData('text/plain', text.toUpperCase());
    event.preventDefault();
}

export function enableUppercaseCopy() {
    activeInstances += 1;

    if (activeInstances === 1) {
        document.addEventListener('copy', uppercaseCopyHandler);
    }

    return () => {
        activeInstances = Math.max(0, activeInstances - 1);

        if (activeInstances === 0) {
            document.removeEventListener('copy', uppercaseCopyHandler);
        }
    };
}
