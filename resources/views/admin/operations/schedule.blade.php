@extends('layouts.admin')
@section('title', 'Edit schedule')
@section('content')
    <div class="page-heading"><h1>{{ $jobName }}</h1><a href="{{ route('admin.index') }}">Administration</a></div>
    <form method="post" action="{{ route('admin.schedules.update', $rule->job) }}" class="workspace-panel operations-form" data-operations-schedule>
        @csrf
        @method('PUT')
        <input type="hidden" name="is_enabled" value="0">
        <x-forms.checkbox label="Enabled" name="is_enabled" :checked="(bool) old('is_enabled', $rule->is_enabled)" />
        <x-forms.select label="Schedule type" name="type" required>
            @foreach (['cron' => 'Crontab', 'interval' => 'Interval', 'clocked' => 'One-off (clocked)', 'solar' => 'Solar event'] as $key => $label)
                <option value="{{ $key }}" @selected(old('type', $rule->type) === $key)>{{ $label }}</option>
            @endforeach
        </x-forms.select>
        <x-forms.input label="Time zone" name="timezone" :value="$rule->timezone" required />
        <fieldset data-schedule-type="cron">
            <legend>Crontab</legend>
            <x-forms.input label="Cron expression" name="expression" :value="$rule->settings['expression'] ?? ''" maxlength="120" />
            <p>Enter minute, hour, day of month, month, and day of week.</p>
        </fieldset>
        <fieldset data-schedule-type="interval">
            <legend>Interval</legend>
            <x-forms.input label="Minutes between runs" name="minutes" type="number" :value="$rule->settings['minutes'] ?? ''" min="1" max="525600" />
        </fieldset>
        <fieldset data-schedule-type="clocked">
            <legend>One-off run</legend>
            <x-forms.input label="Local date and time" name="at" type="datetime-local"
                :value="isset($rule->settings['at']) ? \Carbon\CarbonImmutable::parse($rule->settings['at'])->setTimezone($rule->timezone)->format('Y-m-d\TH:i') : ''" />
        </fieldset>
        <fieldset data-schedule-type="solar">
            <legend>Solar event</legend>
            <x-forms.select label="Event" name="event">
                @foreach ($solarEvents as $key => $label)
                    <option value="{{ $key }}" @selected(old('event', $rule->settings['event'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </x-forms.select>
            <x-forms.input label="Latitude" name="latitude" type="number" step="any" :value="$rule->settings['latitude'] ?? ''" min="-90" max="90" />
            <x-forms.input label="Longitude" name="longitude" type="number" step="any" :value="$rule->settings['longitude'] ?? ''" min="-180" max="180" />
        </fieldset>
        <div><x-button>Save schedule</x-button></div>
    </form>
@endsection
