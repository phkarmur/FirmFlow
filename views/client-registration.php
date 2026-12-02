<form class="settings-form client-create-form" method="post" action="<?= e($http->url('/api/v1/clients')) ?>" data-api-form data-workbench-close data-client-create>
    <label for="name"><span>Client Legal Name <span class="required-mark" aria-hidden="true">*</span></span>
        <input id="name" name="name" maxlength="255" required placeholder="e.g. Reliance Industries Limited or Rahul Sharma">
    </label>
    <div class="client-create-pan">
        <label for="pan">PAN (AES-256 Encrypted at rest)
            <input id="pan" name="pan" maxlength="10" autocomplete="off" data-client-pan placeholder="e.g. ABCDE1234F" class="input-mono" aria-describedby="pan-hint">
        </label>
        <span class="client-pan-detected" data-pan-detected hidden></span>
        <p class="field-hint" id="pan-hint">Entity type is auto-detected from 4th character (P=Individual, C=Company, F=Firm, H=HUF, T=Trust).</p>
    </div>
    <label for="client_type"><span>Entity Type <span class="required-mark" aria-hidden="true">*</span></span>
        <select name="client_type" id="client_type">
            <?php foreach ($types as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= $value === 'company' ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label for="gstin">GSTIN (15 Digits)
        <input id="gstin" name="gstin" maxlength="15" data-uppercase placeholder="e.g. 27ABCDE1234F1Z5" class="input-mono">
    </label>
    <div class="workbench-fields">
        <label for="email">Primary Email <input id="email" type="email" name="email" maxlength="254" placeholder="accounts@client.com"></label>
        <label for="phone">Phone / Mobile <input id="phone" type="tel" name="phone" maxlength="25" placeholder="+91 98765 43210"></label>
    </div>
    <p role="status" data-form-status></p>
    <div class="dialog-actions client-dialog-actions">
        <button type="button" class="btn-secondary" data-close-dialog data-return-url="<?= e($http->url('/clients')) ?>">Cancel</button>
        <button type="submit">Save Client</button>
    </div>
</form>
