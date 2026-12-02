document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-task-number]');
    if (!button) return;
    const number = button.closest('[data-task-banner]').querySelector('[data-task-number]');
    try {
        await navigator.clipboard.writeText(number.textContent);
        button.setAttribute('data-copied', '');
        button.setAttribute('aria-label', 'Task number copied');
        setTimeout(() => {
            button.removeAttribute('data-copied');
            button.setAttribute('aria-label', 'Copy task number');
        }, 2000);
    } catch {
        const range = document.createRange();
        range.selectNodeContents(number);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
    }
});

document.addEventListener('change', event => {
    const input = event.target;
    if (input.matches('[data-task-file-drop] input') && input.files.length) input.form.requestSubmit();
});
document.addEventListener('dragover', event => {
    if (event.target.closest('[data-task-file-drop]')) event.preventDefault();
});
document.addEventListener('drop', event => {
    const zone = event.target.closest('[data-task-file-drop]');
    if (!zone) return;
    event.preventDefault();
    const file = event.dataTransfer.files[0];
    if (!file) return;
    const input = zone.querySelector('input');
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
    input.form.requestSubmit();
});
