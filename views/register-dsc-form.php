<?php
use FirmFlow\DscRegister;

$editing = $dsc !== null;
$linked = $editing ? array_column($dsc['clients'], 'id') : [];
$value = static fn (string $key, string $default = ''): string => (string) ($dsc[$key] ?? $default);
$options = static function (array $choices, string $selected): void {
    foreach ($choices as $key => $label) {
        echo '<option value="'.e($key).'"'.($key === $selected ? ' selected' : '').'>'.e($label).'</option>';
    }
};
usort($clientOptions, static fn (array $a, array $b): int => [!in_array($a['id'], $linked, true), $a['name']] <=> [!in_array($b['id'], $linked, true), $b['name']]);
?>
<form class="settings-form register-form" method="post" action="<?= e($http->url('/api/v1/registers/dsc'.($editing ? '/'.$dsc['id'] : ''))) ?>"
    data-api-form data-method="<?= $editing ? 'PATCH' : 'POST' ?>" data-workbench-close data-redirect="<?= e($http->url('/registers/dsc')) ?>" data-register-form>
    <fieldset class="register-section">
        <legend>Holder</legend>
        <div class="workbench-fields">
            <label for="dsc-holder"><span>Holder name <span class="required-mark" aria-hidden="true">*</span></span>
                <input id="dsc-holder" name="holder_name" maxlength="150" required value="<?= e($value('holder_name')) ?>" placeholder="As printed on the certificate">
            </label>
            <div class="register-pan">
                <label for="dsc-pan">Holder PAN
                    <input id="dsc-pan" name="pan" maxlength="10" autocomplete="off" class="input-mono" placeholder="<?= $editing && $dsc['holder_pan_masked'] ? 'Saved: '.e($dsc['holder_pan_masked']) : 'ABCDE1234F' ?>"
                        pattern="[A-Za-z]{5}[0-9]{4}[A-Za-z]" title="5 letters, 4 digits, 1 letter" aria-describedby="dsc-pan-hint">
                </label>
                <p class="field-hint" id="dsc-pan-hint"><?= $editing && $dsc['holder_pan_masked'] ? 'Stored encrypted and shown masked. Type a new PAN only to change it.' : 'Optional. Stored encrypted and shown masked.' ?></p>
                <?php if ($editing && $dsc['holder_pan_masked']): ?>
                    <label class="check-row"><input type="checkbox" name="remove_pan" data-boolean> Remove saved PAN</label>
                <?php endif; ?>
            </div>
        </div>
    </fieldset>

    <fieldset class="register-section">
        <legend>Certificate</legend>
        <div class="workbench-fields register-fields-3">
            <label for="dsc-class">Class<select id="dsc-class" name="dsc_class"><?php $options(DscRegister::CLASSES, $value('dsc_class', 'class3')); ?></select></label>
            <label for="dsc-type">Type<select id="dsc-type" name="dsc_type"><?php $options(DscRegister::TYPES, $value('dsc_type', 'signing')); ?></select></label>
            <label for="dsc-authority">Issuing authority<select id="dsc-authority" name="authority"><?php $options(DscRegister::AUTHORITIES, $value('authority', 'emudhra')); ?></select></label>
        </div>
        <div class="workbench-fields">
            <label for="dsc-from"><span>Valid from <span class="required-mark" aria-hidden="true">*</span></span>
                <input id="dsc-from" type="date" name="valid_from" required value="<?= e($value('valid_from')) ?>" data-register-from>
            </label>
            <label for="dsc-to"><span>Valid to (expiry) <span class="required-mark" aria-hidden="true">*</span></span>
                <input id="dsc-to" type="date" name="valid_to" required value="<?= e($value('valid_to')) ?>" data-register-to>
            </label>
        </div>
        <?php if ($editing): ?>
            <p class="field-hint register-renew-hint"><?php icon('History'); ?> Renewed? Enter the new validity dates. The old expiry (<?= e(firmDate($dsc['valid_to'], $firm)) ?>) is kept in the history.</p>
        <?php else: ?>
            <p class="field-hint" data-register-validity hidden></p>
        <?php endif; ?>
    </fieldset>

    <fieldset class="register-section">
        <legend>Token</legend>
        <div class="workbench-fields">
            <label for="dsc-serial">Token serial number
                <input id="dsc-serial" name="token_serial" maxlength="100" class="input-mono register-serial" value="<?= e($value('token_serial')) ?>" placeholder="e.g. 2A8F0C41">
            </label>
            <label for="dsc-slot">Slot / box number
                <input id="dsc-slot" name="storage_location" maxlength="100" value="<?= e($value('storage_location')) ?>" placeholder="e.g. Cabinet B · Slot 14">
            </label>
        </div>
        <label for="dsc-hint">Password hint
            <input id="dsc-hint" name="password_hint" maxlength="255" autocomplete="off" value="<?= e($value('password_hint')) ?>" aria-describedby="dsc-hint-note" placeholder="e.g. Usual client pattern, ask Ramesh">
        </label>
        <p class="ff-alert ff-alert-warn register-pin-note" id="dsc-hint-note"><span><?php icon('Lock'); ?> <strong>Hint only — never the PIN.</strong> Do not type the token password here. Anyone with access to the register can read this hint.</span></p>
    </fieldset>

    <fieldset class="register-section">
        <legend>Linked clients <span class="register-legend-note" data-register-picked><?= e(count($linked)) ?> selected</span></legend>
        <p class="field-hint">A director's DSC can sign for several companies — tick each client it is used for.</p>
        <?php if (!$clientOptions): ?>
            <p class="muted">No active clients yet.</p>
        <?php else: ?>
            <label class="client-search register-picker-search"><span class="visually-hidden">Filter clients</span><?php icon('Search'); ?>
                <input type="search" placeholder="Filter clients" autocomplete="off" data-register-picker-filter>
            </label>
            <div class="register-picker" data-register-picker>
                <?php foreach ($clientOptions as $option): ?>
                    <label class="check-row" data-register-option="<?= e(mb_strtolower($option['name'])) ?>">
                        <input type="checkbox" name="client_ids" value="<?= e($option['id']) ?>" data-array<?= in_array($option['id'], $linked, true) ? ' checked' : '' ?>>
                        <span><?= e($option['name']) ?><?= $option['is_active'] ? '' : ' <span class="client-flag">Inactive</span>' ?></span>
                    </label>
                <?php endforeach; ?>
                <p class="muted register-picker-empty" data-register-picker-empty hidden>No clients match.</p>
            </div>
        <?php endif; ?>
    </fieldset>

    <?php if (!$editing): ?>
        <fieldset class="register-section">
            <legend>Where is the token now?</legend>
            <div class="register-segment" role="radiogroup" aria-label="Current custody">
                <?php foreach (DscRegister::CUSTODY as $key => $label): ?>
                    <label><input type="radio" name="custody" value="<?= e($key) ?>" data-register-switch<?= $key === 'office' ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
            <fieldset class="workbench-fields register-cond" data-show-when="custody" data-show-value="client" hidden disabled>
                <label for="dsc-party-name"><span>Client contact holding it <span class="required-mark" aria-hidden="true">*</span></span>
                    <input id="dsc-party-name" name="party_name" maxlength="150" required></label>
                <label for="dsc-party-client">For client
                    <select id="dsc-party-client" name="party_client_id" data-nullable>
                        <option value="">—</option>
                        <?php foreach ($clientOptions as $option): ?><option value="<?= e($option['id']) ?>"><?= e($option['name']) ?></option><?php endforeach; ?>
                    </select></label>
            </fieldset>
            <fieldset class="register-cond" data-show-when="custody" data-show-value="staff" hidden disabled>
                <label for="dsc-party-user"><span>Staff member holding it <span class="required-mark" aria-hidden="true">*</span></span>
                    <select id="dsc-party-user" name="party_user_id" required>
                        <option value="">Choose staff</option>
                        <?php foreach ($staff as $person): ?><option value="<?= e($person['id']) ?>"><?= e($person['full_name']) ?></option><?php endforeach; ?>
                    </select></label>
            </fieldset>
        </fieldset>
    <?php else: ?>
        <p class="register-custody-note"><?php icon($dsc['custody'] === 'office' ? 'Archive' : 'ArrowUpFromLine'); ?>
            <?= e(DscRegister::CUSTODY[$dsc['custody']]) ?><?= $dsc['custody'] !== 'office' ? ': '.e($dsc['custody_name']) : '' ?>.
            Custody changes only through <strong>Give out</strong> and <strong>Receive back</strong>, so every movement is logged.</p>
    <?php endif; ?>

    <label for="dsc-notes">Notes <textarea id="dsc-notes" name="notes" rows="2" maxlength="5000"><?= e($value('notes')) ?></textarea></label>
    <div class="client-check-row">
        <label class="check-row"><input type="checkbox" name="is_active" data-boolean<?= ($dsc['is_active'] ?? 1) ? ' checked' : '' ?>> Active (uncheck for surrendered or revoked tokens)</label>
    </div>
    <div class="client-dialog-actions">
        <button type="button" class="btn-secondary" data-close-dialog data-return-url="<?= e($http->url('/registers/dsc')) ?>">Cancel</button>
        <button type="submit"><?= $editing ? 'Save changes' : 'Add DSC' ?></button>
    </div>
    <p role="status" data-form-status></p>
</form>
