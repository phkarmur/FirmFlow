<?php

declare(strict_types=1);

use FirmFlow\Http;

function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf(Http $http): void
{
    echo '<input type="hidden" name="_token" value="'.e($http->token()).'">';
}

function icon(string $name, string $class = ''): void
{
    static $icons;
    $icons ??= require dirname(__DIR__).'/views/icons.php';
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="'.e(trim('workspace-icon '.$class)).'"
        aria-hidden="true" focusable="false">'.($icons[$name] ?? '').'</svg>';
}

function firmDate(?string $date, array $firm, bool $withTime = false): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    $format = match ($firm['date_format']) {
        'DD/MM/YYYY' => 'd/m/Y',
        'YYYY-MM-DD' => 'Y-m-d',
        default => 'd-m-Y',
    };

    $value = new DateTimeImmutable($date);
    if ($withTime) {
        $value = $value->setTimezone(new DateTimeZone($firm['timezone']));
        $format .= ' h:i A';
    }

    return $value->format($format);
}

function taskListUrl(Http $http, array $query): string
{
    return $http->url('/tasks'.($query ? '?'.http_build_query($query) : ''));
}

function workbenchDialog(string $id, string $heading, string $class = '', ?Closure $content = null): void
{
    ?>
    <dialog id="<?= e($id) ?>" aria-labelledby="<?= e($id.'-heading') ?>" data-workbench-dialog class="<?= e(trim('workbench-dialog '.$class)) ?>">
        <header class="page-heading">
            <h2 id="<?= e($id.'-heading') ?>" tabindex="-1"><?= e($heading) ?></h2>
            <form method="dialog"><button type="submit" title="Close" aria-label="Close"><?php icon('X'); ?></button></form>
        </header>
        <div data-workbench-content><?php if ($content) $content(); ?></div>
    </dialog>
    <?php
}

function htmlAttributes(array $attributes): string
{
    $html = '';
    foreach ($attributes as $name => $value) {
        if ($value !== null && $value !== false) {
            $html .= ' '.$name.($value === true ? '' : '="'.e($value).'"');
        }
    }

    return $html;
}

function inputField(string $label, string $name, string|int|null $value = null, array $attributes = []): void
{
    echo '<label'.htmlAttributes(['for' => $attributes['id'] ?? null]).'>'.e($label).'<input'.htmlAttributes($attributes + [
        'name' => $name, 'type' => 'text', 'value' => $value,
    ]).'></label>';
}

function textField(string $label, string $name, ?string $value = null, array $attributes = []): void
{
    echo '<label'.htmlAttributes(['for' => $attributes['id'] ?? null]).'>'.e($label)
        .'<textarea'.htmlAttributes($attributes + ['name' => $name]).'>'.e($value).'</textarea></label>';
}

function selectField(string $label, string $name, array $options, string|int|array|null $selected = null, array $attributes = []): void
{
    echo '<label'.htmlAttributes(['for' => $attributes['id'] ?? null]).'>'.e($label)
        .'<select'.htmlAttributes($attributes + ['name' => $name]).'>';
    foreach ($options as $value => $caption) {
        echo '<option value="'.e($value).'"'.(is_array($selected) ? (in_array($value, $selected, true) ? ' selected' : '') : ((string) $value === $selected && $selected !== null ? ' selected' : '')).'>'.e($caption).'</option>';
    }
    echo '</select></label>';
}

function checkboxField(string $label, string $name, bool $checked, array $attributes = []): void
{
    echo '<label class="check-row"><input'.htmlAttributes($attributes + [
        'name' => $name, 'type' => 'checkbox', 'value' => '1', 'checked' => $checked, 'data-boolean' => true,
    ]).'>'.e($label).'</label>';
}

function actionStart(string $url, string $method = 'POST', array $hidden = [], array $attributes = []): void
{
    echo '<form method="post" action="'.e($url).'" data-api-form data-method="'.e($method).'"'.htmlAttributes($attributes + [
        'data-reload' => true, 'class' => 'settings-form task-action',
    ]).'>';
    foreach ($hidden as $name => $value) {
        echo '<input type="hidden" name="'.e($name).'" value="'.e($value).'">';
    }
}

function actionEnd(?string $label = null, array $attributes = []): void
{
    if ($label !== null) {
        echo '<button type="submit"'.htmlAttributes($attributes).'>'.e($label).'</button>';
    }
    echo '<p role="status" data-form-status></p></form>';
}
