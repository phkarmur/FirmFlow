<?php
use FirmFlow\DscRegister;

$giving = $action === 'give';
$nowLocal = (new DateTimeImmutable('now', new DateTimeZone($firm['timezone'])))->format('Y-m-d\TH:i');
$linkedIds = array_column($dsc['clients'], 'id');
$others = array_filter($clientOptions, static fn (array $option): bool => !in_array($option['id'], $linkedIds, true));
$status = DscRegister::status($dsc['valid_to'], $today);
?>
<form class="settings-form register-form" method="post" action="<?= e($http->url('/api/v1/registers/dsc/'.$dsc['id'].'/'.($giving ? 'give_out' : 'receive_back'))) ?>"
    data-api-form data-workbench-close data-redirect="<?= e($http->url('/registers/dsc')) ?>" data-register-form>
    <div class="register-move-card">
        <span class="register-move-icon" data-direction="<?= $giving ? 'out' : 'in' ?>"><?php icon($giving ? 'ArrowUpFromLine' : 'ArrowDownToLine'); ?></span>
        <div>
            <strong><?= e($dsc['holder_name']) ?></strong>
            <small><?= e(DscRegister::AUTHORITIES[$dsc['authority']] ?? '') ?><?= $dsc['token_serial'] ? ' · '.e($dsc['token_serial']) : '' ?><?= $dsc['storage_location'] ? ' · '.e($dsc['storage_location']) : '' ?></small>
            <?php if (!$giving): ?>
                <small>Out with <strong><?= e($dsc['custody_name']) ?></strong> (<?= e(strtolower(DscRegister::CUSTODY[$dsc['custody']])) ?>)<?= $dsc['custody_since'] ? ' since '.e(firmDate($dsc['custody_since'], $firm, true)) : '' ?></small>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($giving && $status === 'expired'): ?>
        <p class="ff-alert ff-alert-warn"><span><?php icon('AlertTriangle'); ?> This certificate expired on <?= e(firmDate($dsc['valid_to'], $firm)) ?>. It cannot sign filings until renewed.</span></p>
    <?php endif; ?>
    <?php if ($giving && $dsc['custody'] !== 'office'): ?>
        <p class="ff-alert ff-alert-error"><span>This DSC is already out with <?= e($dsc['custody_name']) ?>. Receive it back first.</span></p>
    <?php elseif (!$giving && $dsc['custody'] === 'office'): ?>
        <p class="ff-alert ff-alert-ok"><span>This DSC is already in the office.</span></p>
    <?php endif; ?>

    <?php if ($giving): ?>
        <div class="register-segment" role="radiogroup" aria-label="Give to">
            <label><input type="radio" name="party_type" value="client" data-register-switch checked><span><?php icon('Building2'); ?> Client contact</span></label>
            <label><input type="radio" name="party_type" value="staff" data-register-switch><span><?php icon('Users'); ?> Staff member</span></label>
        </div>
        <fieldset class="workbench-fields register-cond" data-show-when="party_type" data-show-value="client">
            <label for="move-party-name"><span>Given to (contact name) <span class="required-mark" aria-hidden="true">*</span></span>
                <input id="move-party-name" name="party_name" maxlength="150" required placeholder="Person collecting the token"></label>
            <label for="move-party-client">Client
                <select id="move-party-client" name="party_client_id" data-nullable>
                    <?php if ($dsc['clients']): ?>
                        <optgroup label="Linked clients">
                            <?php foreach ($dsc['clients'] as $index => $client): ?><option value="<?= e($client['id']) ?>"<?= $index === 0 ? ' selected' : '' ?>><?= e($client['name']) ?></option><?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <option value=""<?= $dsc['clients'] ? '' : ' selected' ?>>— Not for a specific client</option>
                    <?php if ($others): ?>
                        <optgroup label="Other clients">
                            <?php foreach ($others as $option): ?><option value="<?= e($option['id']) ?>"><?= e($option['name']) ?></option><?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select></label>
        </fieldset>
        <fieldset class="register-cond" data-show-when="party_type" data-show-value="staff" hidden disabled>
            <label for="move-party-user"><span>Given to (staff) <span class="required-mark" aria-hidden="true">*</span></span>
                <select id="move-party-user" name="party_user_id" required>
                    <option value="">Choose staff</option>
                    <?php foreach ($staff as $person): ?><option value="<?= e($person['id']) ?>"><?= e($person['full_name']) ?></option><?php endforeach; ?>
                </select></label>
        </fieldset>
        <label for="move-purpose"><span>Purpose <span class="required-mark" aria-hidden="true">*</span></span>
            <input id="move-purpose" name="purpose" maxlength="255" required placeholder="Why is the token leaving the office?" data-register-preset-target>
        </label>
        <div class="reason-presets" aria-label="Common purposes">
            <?php foreach (['ITR filing', 'GST return', 'ROC / MCA filing', 'Tax audit upload', 'Renewal', 'Client requested'] as $preset): ?>
                <button type="button" data-register-preset="<?= e($preset) ?>" aria-pressed="false"><?= e($preset) ?></button>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <label for="move-party-name">Received from
            <input id="move-party-name" name="party_name" maxlength="150" value="<?= e($dsc['custody_name']) ?>">
        </label>
        <label for="move-purpose">Remarks
            <input id="move-purpose" name="purpose" maxlength="255" placeholder="Optional, e.g. returned after filing">
        </label>
    <?php endif; ?>
    <label for="move-when">Date and time
        <input id="move-when" type="datetime-local" name="occurred_at" value="<?= e($nowLocal) ?>" max="<?= e($nowLocal) ?>" required>
    </label>
    <p class="field-hint">Recorded by <?= e($actor['full_name']) ?>. Custody updates automatically.</p>
    <div class="client-dialog-actions">
        <button type="button" class="btn-secondary" data-close-dialog data-return-url="<?= e($http->url('/registers/dsc')) ?>">Cancel</button>
        <button type="submit"><?php icon($giving ? 'ArrowUpFromLine' : 'ArrowDownToLine'); ?> <?= $giving ? 'Give out' : 'Receive back' ?></button>
    </div>
    <p role="status" data-form-status></p>
</form>
