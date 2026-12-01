@extends('layouts.admin')
@section('title', 'Firm settings')
@section('content')
    @php($canEdit = auth()->user()->isSuperadmin())
    @php($timezones = array_unique([$firm->timezone, 'Asia/Kolkata', 'Asia/Kathmandu', 'Asia/Dubai', 'Asia/Singapore', 'Europe/London', 'America/New_York', 'UTC']))
    <div class="firm-settings-workspace">
        <form method="post" action="{{ route('api.accounts.firm.update') }}" data-api-form data-method="PATCH" data-dirty-form data-firm-settings>
            <div class="page-heading workbench-heading">
                <div>
                    <h1><x-theme::icon name="Settings" /> Firm settings</h1>
                    <p class="muted">Rules for the whole firm. The audit log records every change.</p>
                </div>
                @if ($canEdit)<button type="submit" data-dirty-submit disabled>Save changes</button>@endif
            </div>
            @unless ($canEdit)<p class="workbench-warning">You can view these settings. Only the Superadmin can change firm settings.</p>@endunless
            <p role="status" data-form-status></p>

            <x-theme::card heading="Firm">
                <fieldset class="firm-settings-fields workbench-fields" @disabled(!$canEdit)>
                    <x-forms.input label="Display name" name="name" :value="$firm->name" maxlength="255" required />
                    <x-forms.input label="Legal name" name="legal_name" :value="$firm->legal_name" maxlength="255" />
                </fieldset>
                <div class="firm-settings-logo">
                    <strong>Logo</strong>
                    <div class="workbench-actions">
                        <div class="firm-logo-preview">
                            @if ($firm->logo)<img src="{{ '/media/'.$firm->logo }}" alt="Firm logo">@else<span>No logo</span>@endif
                        </div>
                        @if ($canEdit)
                            <div>
                                <label class="secondary-link">
                                    {{ $firm->logo ? 'Replace' : 'Upload' }}
                                    <input type="file" name="logo" form="firm-logo-upload" accept="image/png,image/jpeg,image/webp" class="visually-hidden" required data-upload-logo>
                                </label>
                                @if ($firm->logo)<button class="secondary-link" type="submit" form="firm-logo-remove">Remove</button>@endif
                                <p class="muted">PNG, JPEG or WebP, up to 1 MB. Shown in the top bar.</p>
                            </div>
                        @else
                            <p class="muted">Only the Superadmin can change the logo.</p>
                        @endif
                    </div>
                </div>
            </x-theme::card>

            <x-theme::card heading="Staff permissions">
                <fieldset class="firm-settings-fields" @disabled(!$canEdit)>
                    @foreach ([
                        'staff_can_create_task' => ['Staff can create tasks', 'Default for all staff. Set exceptions on the Team page.'],
                        'staff_can_complete' => ['Staff can mark tasks completed', 'When enabled, an assigned user or task leader can complete a task.'],
                        'allow_pickup' => ['Staff can pick up unassigned tasks', 'Staff can see the unassigned pool and assign a task to themselves.'],
                    ] as $name => [$label, $description])
                        <label class="firm-setting-toggle">
                            <span><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
                            <input type="checkbox" role="switch" name="{{ $name }}" data-boolean @checked($firm->{$name})>
                        </label>
                    @endforeach
                </fieldset>
                <a href="{{ route('team.index') }}">Manage task creation exceptions on the Team page</a>
            </x-theme::card>

            <x-theme::card heading="Rules and region">
                <fieldset class="firm-settings-fields workbench-fields" @disabled(!$canEdit)>
                    <x-forms.input label="Long-due after (days)" name="long_due_days" type="number" min="1" max="365" :value="$firm->long_due_days" required />
                    <x-forms.input label="Largest file upload (MB)" name="max_upload_mb" type="number" min="1" max="50" :value="$firm->max_upload_mb" required />
                    <x-forms.select label="Timezone" name="timezone">
                        @foreach ($timezones as $timezone)<option @selected($firm->timezone === $timezone)>{{ $timezone }}</option>@endforeach
                    </x-forms.select>
                    <x-forms.select label="Financial year starts in" name="fy_start_month" :disabled="$hasTasks">
                        @foreach (range(1, 12) as $month)
                            <option value="{{ $month }}" @selected($firm->fy_start_month === $month)>{{ \Carbon\CarbonImmutable::create(2000, $month, 1)->format('F') }}</option>
                        @endforeach
                    </x-forms.select>
                    <div>
                        <x-forms.select label="Date format" name="date_format">
                            @foreach (['DD-MM-YYYY', 'DD/MM/YYYY', 'YYYY-MM-DD'] as $format)<option @selected($firm->date_format === $format)>{{ $format }}</option>@endforeach
                        </x-forms.select>
                        <small class="muted">Example <output data-date-example>{{ \App\Helpers\FirmDate::display('2026-11-20', $firm) }}</output></small>
                    </div>
                    @if ($hasTasks)<p class="muted">The start month is locked because the firm has tasks.</p>@endif
                </fieldset>
            </x-theme::card>
        </form>

        @if ($canEdit)
            <form id="firm-logo-upload" method="post" action="{{ route('api.accounts.firm.logo.store') }}" enctype="multipart/form-data" data-api-form data-reload>
                <noscript><button type="submit">Upload logo</button></noscript>
                <p role="status" data-form-status></p>
            </form>
            @if ($firm->logo)
                <form id="firm-logo-remove" method="post" action="{{ route('api.accounts.firm.logo.destroy') }}" data-api-form data-method="DELETE" data-reload data-confirm="Remove the firm logo?">
                    <p role="status" data-form-status></p>
                </form>
            @endif
        @endif

        <section aria-labelledby="settings-calendar-heading">
            <div class="page-heading"><h2 id="settings-calendar-heading">Statutory Compliance Calendar</h2>
                <a class="secondary-link" href="{{ route('services.new', 'compliance-calendar') }}" data-open-dialog="catalog-editor" data-dialog-title="Add calendar event">+ Add event</a>
            </div>
            @include('frontend.services.calendar-table')
        </section>
        <x-workbench-dialog id="catalog-editor" heading="Calendar event" />
    </div>
@endsection
