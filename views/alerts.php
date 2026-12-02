<?php if (!empty($errors)): ?>
    <div class="ff-alert ff-alert-error" role="alert">
        <div>
            <?php foreach ($errors as $messages): ?>
                <?php foreach ((array) $messages as $message): ?><div><?= e($message) ?></div><?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        <button type="button" data-dismiss aria-label="Dismiss" title="Dismiss">×</button>
    </div>
<?php endif; ?>
<?php if (!empty($notice)): ?>
    <div class="ff-alert ff-alert-ok" role="status">
        <div><?= e($notice) ?></div>
        <button type="button" data-dismiss aria-label="Dismiss" title="Dismiss">×</button>
    </div>
<?php endif; ?>
