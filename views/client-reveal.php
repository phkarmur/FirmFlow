<p>Client <strong><?= e($client['name']) ?></strong> (<?= e($client['pan_masked'] ?: 'PAN unavailable') ?>)</p>
<p class="ff-alert ff-alert-warn">The firm security audit log records your identity, reason, and the time when you reveal a PAN.</p>
<form class="settings-form" action="<?= e($http->url('/api/v1/clients/'.$client['id'].'/reveal_pan')) ?>" method="post" data-api-form data-pan-reveal>
    <p class="client-reveal-presets-label">Quick audit reason presets (click to apply):</p>
    <div class="reason-presets" aria-label="Audit reason presets">
        <?php foreach (['ITR E-Filing & Verification', 'ROC / MCA Annual Compliance', 'GST Notice / Scrutiny Response',
            'Form 15CA/CB Certification', 'Bank Credit Facility / Loan Dossier', 'Faceless Assessment Submission'] as $reason): ?>
            <button type="button" data-reveal-reason="<?= e($reason) ?>"><?= e($reason) ?></button>
        <?php endforeach; ?>
    </div>
    <label for="reason"><span>Documented Reason for Decryption <span class="required-mark" aria-hidden="true">*</span></span>
        <textarea id="reason" name="reason" minlength="3" rows="2" required placeholder="Specify why the unmasked PAN is required for practice filing..."></textarea>
    </label>
    <button type="submit"><?php icon('Eye'); ?> Reveal PAN &amp; Log Audit</button>
    <p role="status" data-form-status></p>
</form>
<div class="workbench-pan-result" hidden>
    <output aria-label="Revealed PAN"></output>
    <button type="button" class="btn-secondary" data-copy-pan><?php icon('Copy'); ?> Copy Full PAN</button>
    <p role="status"></p>
</div>
