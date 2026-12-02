<?php
use FirmFlow\OperationsSchedules;
$settings = $rule['settings'];
$form = $input + $rule + $settings;
if (!isset($input['at']) && isset($settings['at'])) {
    $form['at'] = (new DateTimeImmutable($settings['at']))->setTimezone(new DateTimeZone($rule['timezone']))->format('Y-m-d\TH:i');
}
$text = static fn (string $key): ?string => is_scalar($form[$key] ?? null) ? (string) $form[$key] : null;
?>
<div class="page-heading"><h1><?= e(OperationsSchedules::JOBS[$job][0]) ?></h1><a href="<?= e($http->url('/admin')) ?>">Administration</a></div>
<form method="post" action="<?= e($http->url('/admin/schedules/'.$job)) ?>" class="workspace-panel operations-form" data-operations-schedule>
    <?php csrf($http); ?>
    <input type="hidden" name="_method" value="PUT">
    <input type="hidden" name="is_enabled" value="0">
    <?php
    checkboxField('Enabled', 'is_enabled', filter_var($text('is_enabled'), FILTER_VALIDATE_BOOLEAN));
    selectField('Schedule type', 'type', ['cron' => 'Crontab', 'interval' => 'Interval', 'clocked' => 'One-off (clocked)', 'solar' => 'Solar event'],
        $text('type'), ['required' => true]);
    inputField('Time zone', 'timezone', $text('timezone'), ['required' => true]);
    ?>
    <fieldset data-schedule-type="cron">
        <legend>Crontab</legend>
        <?php inputField('Cron expression', 'expression', $text('expression'), ['maxlength' => 120]); ?>
        <p>Enter minute, hour, day of month, month, and day of week.</p>
    </fieldset>
    <fieldset data-schedule-type="interval">
        <legend>Interval</legend>
        <?php inputField('Minutes between runs', 'minutes', $text('minutes'), ['type' => 'number', 'min' => 1, 'max' => 525600]); ?>
    </fieldset>
    <fieldset data-schedule-type="clocked">
        <legend>One-off run</legend>
        <?php inputField('Local date and time', 'at', $text('at'), ['type' => 'datetime-local']); ?>
    </fieldset>
    <fieldset data-schedule-type="solar">
        <legend>Solar event</legend>
        <?php
        selectField('Event', 'event', OperationsSchedules::SOLAR_EVENTS, $text('event'));
        inputField('Latitude', 'latitude', $text('latitude'), ['type' => 'number', 'step' => 'any', 'min' => -90, 'max' => 90]);
        inputField('Longitude', 'longitude', $text('longitude'), ['type' => 'number', 'step' => 'any', 'min' => -180, 'max' => 180]);
        ?>
    </fieldset>
    <div><button type="submit">Save schedule</button></div>
</form>
