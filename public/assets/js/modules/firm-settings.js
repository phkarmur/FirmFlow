const settings = document.querySelector('[data-firm-settings]');
if (settings) {
    const format = settings.elements.date_format;
    const sample = settings.querySelector('[data-date-example]');
    format.addEventListener('change', () => {
        sample.textContent = ({ 'DD-MM-YYYY': '20-11-2026', 'DD/MM/YYYY': '20/11/2026', 'YYYY-MM-DD': '2026-11-20' })[format.value];
    });
    settings.addEventListener('api-form:saved', event => {
        const firm = document.querySelector('.brand-description small');
        if (firm && event.detail.name) firm.textContent = event.detail.name;
    });
}
document.querySelector('[data-upload-logo]')?.addEventListener('change', event => {
    if (event.target.files.length) event.target.form.requestSubmit();
});
