// Billing module UI: unbilled bulk actions, invoice editor totals, receipt allocation. No dependencies.
// Forms post through api-forms.js; this module keeps their hidden JSON fields (lines, allocations) current.
import { apiFormError } from './api-forms.js';

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

/* ---------- money (integer paise, Indian grouping) ---------- */

export function toPaise(value) {
    const text = String(value ?? '').replace(/[,₹\s]/g, '');
    if (text === '') return 0;
    const match = /^(\d{1,12})(?:\.(\d{0,2}))?$/.exec(text);
    if (!match) return NaN;
    return Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
}

export function formatInr(paise, symbol = true) {
    if (!Number.isFinite(paise)) return '—';
    const sign = paise < 0 ? '-' : '';
    const abs = Math.abs(paise);
    let rupees = String(Math.floor(abs / 100));
    if (rupees.length > 3) {
        rupees = rupees.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + rupees.slice(-3);
    }
    return `${sign}${symbol ? '₹' : ''}${rupees}.${String(abs % 100).padStart(2, '0')}`;
}

const toDecimal = (paise) => `${Math.floor(paise / 100)}.${String(paise % 100).padStart(2, '0')}`;
// Same rounding as BillingMoney::tax (half up on integer paise).
const share = (amount, rateHundredths, divisor = 1) => Math.floor((amount * rateHundredths + 5000 * divisor) / (10000 * divisor));
const pct = (hundredths) => `@ ${(hundredths / 100).toFixed(2).replace(/\.?0+$/, '')}%`;

async function postJson(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(body),
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(apiFormError(result));
    return result;
}

/* ---------- unbilled list: selection + bulk actions ---------- */

function wireSelection(root) {
    const boxes = () => [...root.querySelectorAll('[data-bill-task]:not(:disabled)')];
    const counter = root.querySelector('[data-bill-selected-count]');
    const status = root.querySelector('[data-bill-status]');
    const buttons = root.querySelectorAll('[data-bill-bulk]');
    const refresh = () => {
        const picked = boxes().filter((box) => box.checked);
        counter.textContent = `${picked.length} selected`;
        for (const button of buttons) button.disabled = picked.length === 0;
        for (const group of root.querySelectorAll('[data-bill-group]')) {
            const own = [...group.querySelectorAll('[data-bill-task]:not(:disabled)')];
            const toggle = group.querySelector('[data-bill-group-toggle]');
            const on = own.filter((box) => box.checked).length;
            toggle.checked = own.length > 0 && on === own.length;
            toggle.indeterminate = on > 0 && on < own.length;
            toggle.disabled = own.length === 0;
        }
    };
    root.addEventListener('change', (event) => {
        const toggle = event.target.closest('[data-bill-group-toggle]');
        if (toggle) {
            for (const box of toggle.closest('[data-bill-group]').querySelectorAll('[data-bill-task]:not(:disabled)')) box.checked = toggle.checked;
        }
        refresh();
    });
    for (const button of buttons) {
        button.addEventListener('click', async () => {
            const ids = boxes().filter((box) => box.checked).map((box) => box.value);
            if (!ids.length) return;
            if (button.dataset.billConfirm && !window.confirm(button.dataset.billConfirm)) return;
            status.classList.remove('auth-alert-error');
            status.textContent = 'Working…';
            button.setAttribute('aria-busy', 'true');
            for (const other of buttons) other.disabled = true;
            try {
                const extra = button.dataset.billExtra ? JSON.parse(button.dataset.billExtra) : {};
                const result = await postJson(button.dataset.billBulk, { task_ids: ids, ...extra });
                status.textContent = result.message ?? 'Done.';
                if (button.dataset.billAfter) window.location.assign(button.dataset.billAfter);
                else window.location.reload();
            } catch (error) {
                status.textContent = error.message;
                status.classList.add('auth-alert-error');
                refresh();
            } finally {
                button.removeAttribute('aria-busy');
            }
        });
    }
    refresh();
}

/* ---------- invoice editor ---------- */

function wireInvoice(form) {
    const linesField = form.querySelector('[data-bill-lines]');
    const extraBody = form.querySelector('[data-bill-extra-lines]');
    const template = form.querySelector('[data-bill-line-template]');
    const gst = form.querySelector('[data-bill-gst]');
    const rate = form.querySelector('[data-bill-rate]');
    const discount = form.querySelector('[data-bill-discount]');
    const issueFlag = form.querySelector('[data-bill-issue-flag]');
    const dateField = form.querySelector('[data-bill-date]');
    const termsField = form.querySelector('[data-bill-terms]');
    const dueField = form.querySelector('[data-bill-due]');
    const lineCount = form.querySelector('[data-bill-line-count]');
    const out = (key) => form.querySelectorAll(`[data-total="${key}"]`);
    const put = (key, text) => { for (const node of out(key)) node.textContent = text; };
    const show = (key, visible) => { for (const row of form.querySelectorAll(`[data-total-row="${key}"]`)) row.hidden = !visible; };

    const collect = () => {
        const lines = [];
        for (const row of form.querySelectorAll('[data-bill-line]')) {
            const field = (name) => row.querySelector(`[data-field="${name}"]`);
            const include = row.querySelector('[data-bill-include]');
            if (include && (!include.checked || include.disabled)) continue;
            const extra = row.hasAttribute('data-extra');
            const description = field('description').value.trim();
            const amountText = field('amount').value.trim();
            if (extra && description === '' && amountText === '') continue; // blank spare row
            const paise = toPaise(amountText);
            lines.push({
                task_id: row.dataset.taskId ?? null,
                description,
                sac: field('sac').value.trim(),
                amount: Number.isNaN(paise) ? amountText : toDecimal(paise),
                is_taxable: extra ? field('is_taxable').checked : true,
                paise,
            });
        }
        return lines;
    };

    const update = () => {
        const lines = collect();
        linesField.value = JSON.stringify(lines.map(({ paise, ...line }) => line));
        let taxable = 0;
        let nontax = 0;
        let invalid = false;
        for (const line of lines) {
            if (Number.isNaN(line.paise)) { invalid = true; continue; }
            if (line.is_taxable) taxable += line.paise; else nontax += line.paise;
        }
        const off = toPaise(discount?.value);
        const less = Number.isNaN(off) ? 0 : off;
        const value = Math.max(0, taxable - less);
        const mode = gst?.value === 'none' ? 'none' : form.dataset.taxMode;
        const rateH = mode === 'none' ? 0 : toPaise(rate?.value);
        const ok = Number.isFinite(rateH) && rateH <= 10000;
        const half = mode === 'intra' && ok ? share(value, rateH, 2) : 0;
        const igst = mode === 'inter' && ok ? share(value, rateH) : 0;
        put('taxable', formatInr(taxable));
        put('discount', `− ${formatInr(less)}`);
        put('value', formatInr(value));
        put('cgst', formatInr(half));
        put('sgst', formatInr(half));
        put('igst', formatInr(igst));
        put('nontax', formatInr(nontax));
        put('half-rate', ok ? pct(Math.floor(rateH / 2)) : '');
        put('rate', ok ? pct(rateH) : '');
        put('total', invalid ? 'Check amounts' : formatInr(value + 2 * half + igst + nontax));
        show('discount', less > 0);
        show('intra', mode === 'intra');
        show('inter', mode === 'inter');
        show('nontax', nontax > 0);
        if (rate) rate.closest('label').hidden = mode === 'none' && gst?.value === 'none';
        const zero = lines.filter((line) => line.paise === 0).length;
        lineCount.textContent = `${lines.length} line${lines.length === 1 ? '' : 's'}`
            + (zero ? ` · ${zero} without an amount (fine for a draft; needed before issuing)` : '')
            + (less > taxable ? ' · discount is more than the taxable fees' : '');
    };

    const dueFromTerms = () => {
        const days = Number.parseInt(termsField.value, 10);
        if (!dateField.value || !Number.isFinite(days)) return;
        const due = new Date(`${dateField.value}T00:00:00Z`);
        due.setUTCDate(due.getUTCDate() + days);
        dueField.value = due.toISOString().slice(0, 10);
    };

    form.addEventListener('input', (event) => {
        if (event.target === dateField || event.target === termsField) dueFromTerms();
        if (event.target.matches('[data-field="amount"], [data-field="description"]')) {
            const include = event.target.closest('[data-bill-line]')?.querySelector('[data-bill-include]');
            if (include && !include.checked && event.target.matches('[data-field="amount"]') && event.target.value !== '') include.checked = true;
        }
        update();
    });
    form.addEventListener('change', update);
    form.querySelector('[data-bill-add-line]')?.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        extraBody.append(row);
        row.querySelector('[data-field="description"]').focus();
        update();
    });
    form.addEventListener('change', (event) => {
        // A spare line that becomes taxable picks up the default SAC.
        const box = event.target.closest('[data-field="is_taxable"]');
        if (!box) return;
        const sac = box.closest('[data-bill-line]').querySelector('[data-field="sac"]');
        if (box.checked && sac.value === '' && box.dataset.defaultSac) sac.value = box.dataset.defaultSac;
        update();
    });
    form.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-bill-remove-line]');
        if (remove) {
            remove.closest('[data-bill-line]').remove();
            update();
        }
        if (event.target.closest('[data-bill-issue]')) {
            issueFlag.value = '1';
            form.dataset.confirm = event.target.closest('[data-bill-issue]').dataset.billConfirmIssue;
        } else if (event.target.closest('[data-bill-save]')) {
            issueFlag.value = '0';
            delete form.dataset.confirm;
        }
    });
    form.addEventListener('keydown', (event) => {
        // Enter in a field saves a draft, never issues.
        if (event.key === 'Enter' && event.target.matches('input')) {
            issueFlag.value = '0';
            delete form.dataset.confirm;
        }
    });
    update();
}

/* ---------- receipt allocation ---------- */

function wireAllocator(box) {
    const form = box.closest('form');
    const field = box.querySelector('[data-bill-allocations]');
    const inputs = () => [...box.querySelectorAll('[data-bill-alloc]')];
    const amount = form.querySelector('[data-bill-amount]');
    const tds = form.querySelector('[data-bill-tds]');
    const warning = box.querySelector('[data-alloc-warning]');
    const put = (key, text) => { box.querySelector(`[data-alloc-total="${key}"]`).textContent = text; };
    const credit = () => {
        if (box.dataset.credit) return Number(box.dataset.credit);
        const paid = toPaise(amount?.value);
        const deducted = toPaise(tds?.value);
        return (Number.isNaN(paid) ? 0 : paid) + (Number.isNaN(deducted) ? 0 : deducted);
    };
    const auto = () => {
        let left = credit();
        const ordered = inputs();
        const focus = box.dataset.focus;
        if (focus) ordered.sort((a, b) => (b.dataset.invoiceId === focus) - (a.dataset.invoiceId === focus));
        for (const input of ordered) {
            const take = Math.max(0, Math.min(left, Number(input.dataset.balance)));
            input.value = take ? toDecimal(take) : '';
            left -= take;
        }
    };
    const update = () => {
        const rows = [];
        let applied = 0;
        const problems = [];
        for (const input of inputs()) {
            const value = toPaise(input.value);
            input.removeAttribute('aria-invalid');
            if (Number.isNaN(value)) {
                problems.push('Enter amounts like 12500 or 12500.50.');
                input.setAttribute('aria-invalid', 'true');
                rows.push({ invoice_id: input.dataset.invoiceId, amount: input.value });
                continue;
            }
            if (value > Number(input.dataset.balance)) {
                problems.push('An amount is more than that invoice\'s balance.');
                input.setAttribute('aria-invalid', 'true');
            }
            if (value > 0) rows.push({ invoice_id: input.dataset.invoiceId, amount: toDecimal(value) });
            applied += value;
        }
        const total = credit();
        if (applied > total) problems.push('Applied amounts are more than the receipt plus TDS.');
        field.value = JSON.stringify(rows);
        put('credit', formatInr(total));
        put('applied', formatInr(applied));
        put('left', formatInr(total - applied));
        warning.hidden = problems.length === 0;
        warning.textContent = [...new Set(problems)].join(' ');
    };
    form.addEventListener('input', (event) => {
        if (event.target.matches('[data-bill-alloc]')) box.dataset.auto = '0';
        else if ((event.target === amount || event.target === tds) && box.dataset.auto === '1') auto();
        update();
    });
    form.querySelector('[data-bill-auto-allocate]')?.addEventListener('click', () => {
        box.dataset.auto = '1';
        auto();
        update();
    });
    if (box.dataset.auto === '1' && credit() > 0) auto();
    update();
}

function wireChequeFields(form) {
    const mode = form.querySelector('[data-bill-mode]');
    if (!mode) return;
    const sync = () => {
        for (const input of form.querySelectorAll('[data-bill-cheque]')) {
            input.closest('label').hidden = mode.value !== 'cheque';
            input.required = mode.value === 'cheque' && input.name === 'cheque_number';
        }
    };
    mode.addEventListener('change', sync);
    sync();
}

/* ---------- shared bits ---------- */

document.addEventListener('click', (event) => {
    const preset = event.target.closest('[data-bill-preset]');
    if (!preset) return;
    const target = preset.closest('form')?.querySelector('textarea[name="reason"]');
    if (!target) return;
    target.value = preset.dataset.billPreset;
    for (const other of preset.parentElement.querySelectorAll('[data-bill-preset]')) other.setAttribute('aria-pressed', String(other === preset));
    target.focus();
});

document.addEventListener('change', (event) => {
    if (event.target.matches('select[data-bill-autosubmit]') && event.target.value) event.target.form.requestSubmit();
});

// Saved invoices and receipts open their own page.
document.addEventListener('api-form:saved', (event) => {
    const form = event.target;
    if (!form.dataset.billRedirect || !event.detail?.id) return;
    event.preventDefault();
    window.location.assign(form.dataset.billRedirect + encodeURIComponent(event.detail.id));
});

for (const root of document.querySelectorAll('[data-bill-selection]')) wireSelection(root);
for (const form of document.querySelectorAll('form[data-bill-invoice]')) wireInvoice(form);
for (const box of document.querySelectorAll('[data-bill-allocator]')) wireAllocator(box);
for (const form of document.querySelectorAll('form[data-bill-receipt]')) wireChequeFields(form);
