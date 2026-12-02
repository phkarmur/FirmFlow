// shell-ui: area enhancements for the UI parity pass. No dependencies.

// Dismissible alerts (original <Alert onClose>): any .ff-alert with a [data-dismiss] button.
document.addEventListener('click', event => {
    const button = event.target.closest('.ff-alert [data-dismiss]');
    if (!button) return;
    button.closest('.ff-alert').remove();
});

// "Repeat new password" fields: flag a mismatch before submit. The server checks it again.
for (const repeat of document.querySelectorAll('input[name=password_confirmation]')) {
    const first = repeat.form?.elements.new_password;
    if (!first) continue;
    const check = () => repeat.setCustomValidity(repeat.value && repeat.value !== first.value ? 'The new passwords do not match.' : '');
    repeat.addEventListener('input', check);
    first.addEventListener('input', check);
}
