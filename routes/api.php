<?php

use App\Enums\CatalogSection;
use App\Http\Controllers\Admin\FirmController;
use App\Http\Controllers\Admin\MoveTasksController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Api\BulkBatchesController;
use App\Http\Controllers\Api\ClientContactsController;
use App\Http\Controllers\Api\ClientGroupsController;
use App\Http\Controllers\Api\ClientsController;
use App\Http\Controllers\Api\NotificationsController;
use App\Http\Controllers\Api\PeriodsController;
use App\Http\Controllers\Api\PersonalWorkspaceController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\ServiceCatalogController;
use App\Http\Controllers\Api\TaskOperationsController;
use App\Http\Controllers\Api\TasksController;
use App\Http\Controllers\Api\TimeLogsController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\SessionController;
use App\Services\PracticeReports;
use Illuminate\Support\Facades\Route;

foreach ([
    'accounts' => ['users', 'branches'],
    'bulk' => ['batches'],
    'periods' => ['financial-years', 'periods'],
    'services' => array_column(CatalogSection::cases(), 'value'),
] as $module => $resources) {
    Route::get('api/v1/'.$module, fn () => response()->json(array_combine(
        $resources,
        array_map(fn ($resource) => url('api/v1/'.$module.'/'.$resource).'/', $resources),
    )))->middleware('auth')->name('api.'.$module.'.root');
}

Route::prefix('api/v1/auth')->name('api.auth.')->group(function (): void {
    Route::post('login', [SessionController::class, 'login'])->name('login');
    Route::post('password_reset', [PasswordController::class, 'requestReset'])->name('reset.request');
    Route::post('password_reset/confirm', [PasswordController::class, 'confirmReset'])->name('reset.confirm');

    Route::middleware('auth')->group(function (): void {
        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('me', [SessionController::class, 'current'])->name('me');
        Route::post('logout', [SessionController::class, 'logout'])->name('logout');
        Route::post('logout_others', [SessionController::class, 'logoutOthers'])->name('logoutOthers');
        Route::post('change_password', [PasswordController::class, 'change'])->name('change');
    });
});

Route::prefix('api/v1/accounts')->middleware('auth')->name('api.accounts.')->group(function (): void {
    Route::get('users/mentionable', [TeamController::class, 'mentionable'])->name('users.mentionable');
    Route::get('users', [TeamController::class, 'index'])->name('users.index');
    Route::post('users', [TeamController::class, 'store'])->name('users.store');
    Route::get('users/{id}', [TeamController::class, 'show'])->name('users.show');
    Route::patch('users/{id}', [TeamController::class, 'update'])->name('users.update');
    Route::post('users/{id}/set_temporary_password', [TeamController::class, 'temporaryPassword'])->name('users.temporaryPassword');
    Route::post('users/{id}/move_tasks', MoveTasksController::class)->whereUuid('id')->name('users.moveTasks');
    Route::get('branches', [FirmController::class, 'branches'])->name('branches.index');
    Route::get('branches/{id}', [FirmController::class, 'showBranch'])->name('branches.show');
    Route::get('firm', [FirmController::class, 'show'])->name('firm.show');
    Route::patch('firm', [FirmController::class, 'update'])->name('firm.update');
    Route::post('firm/logo', [FirmController::class, 'uploadLogo'])->name('firm.logo.store');
    Route::delete('firm/logo', [FirmController::class, 'deleteLogo'])->name('firm.logo.destroy');
});

Route::prefix('api/v1/clients')->middleware('auth')->name('api.clients.')->group(function (): void {
    Route::apiResource('groups', ClientGroupsController::class)->parameters(['groups' => 'id']);
    Route::apiResource('contacts', ClientContactsController::class)->parameters(['contacts' => 'id']);
    Route::get('download_template', [ClientsController::class, 'template'])->name('template');
    Route::post('import_spreadsheet', [ClientsController::class, 'import'])->name('import');
    Route::get('/', [ClientsController::class, 'index'])->name('index');
    Route::post('/', [ClientsController::class, 'store'])->name('store');
    Route::get('{id}/summary', [ClientsController::class, 'summary'])->whereUuid('id')->name('summary');
    Route::post('{id}/reveal_pan', [ClientsController::class, 'revealPan'])->whereUuid('id')->name('revealPan');
    Route::get('{id}', [ClientsController::class, 'show'])->whereUuid('id')->name('show');
    Route::match(['PUT', 'PATCH'], '{id}', [ClientsController::class, 'update'])->whereUuid('id')->name('update');
    Route::delete('{id}', [ClientsController::class, 'destroy'])->whereUuid('id')->name('destroy');
});

Route::prefix('api/v1/services')->middleware('auth')->name('api.catalog.')->group(function (): void {
    Route::get('task-types/flat_list', [ServiceCatalogController::class, 'flatList'])->name('flat');
    Route::post('task-types/{id}/reorder_{items}', [ServiceCatalogController::class, 'reorder'])
        ->whereUuid('id')->whereIn('items', ['milestones', 'todos'])->name('reorder');

    Route::prefix('{section}')->whereIn('section', array_column(CatalogSection::cases(), 'value'))->group(function (): void {
        Route::get('/', [ServiceCatalogController::class, 'index'])->name('index');
        Route::post('/', [ServiceCatalogController::class, 'store'])->name('store');
        Route::get('{id}', [ServiceCatalogController::class, 'show'])->whereUuid('id')->name('show');
        Route::match(['PUT', 'PATCH'], '{id}', [ServiceCatalogController::class, 'update'])->whereUuid('id')->name('update');
        Route::delete('{id}', [ServiceCatalogController::class, 'destroy'])->whereUuid('id')->name('destroy');
    });
});

Route::prefix('api/v1/periods')->middleware('auth')->name('api.periods.')->group(function (): void {
    Route::get('financial-years', [PeriodsController::class, 'years'])->name('years');
    Route::get('financial-years/{id}', [PeriodsController::class, 'year'])->whereUuid('id')->name('year');
    Route::get('periods/suggest', [PeriodsController::class, 'suggest'])->name('suggest');
    Route::get('periods', [PeriodsController::class, 'index'])->name('index');
    Route::get('periods/{id}', [PeriodsController::class, 'show'])->whereUuid('id')->name('show');
});

Route::prefix('api/v1/tasks')->middleware('auth')->name('api.tasks.')->group(function (): void {
    Route::post('bulk_action', [TaskOperationsController::class, 'bulk'])->name('bulk');
    Route::post('bulk_shift_due_date', [TaskOperationsController::class, 'shift'])->name('shift');
    Route::post('import_spreadsheet', [TaskOperationsController::class, 'import'])->name('import');
    Route::get('download_template', [TaskOperationsController::class, 'template'])->name('template');
    Route::get('export', [TaskOperationsController::class, 'export'])->name('export');
    Route::get('time-logs', [TimeLogsController::class, 'index'])->name('time.index');
    Route::get('time-logs/{id}', [TimeLogsController::class, 'show'])->whereUuid('id')->name('time.show');
    Route::patch('time-logs/{id}', [TimeLogsController::class, 'update'])->whereUuid('id')->name('time.update');
    Route::delete('time-logs/{id}', [TimeLogsController::class, 'destroy'])->whereUuid('id')->name('time.destroy');
    Route::prefix('{section}')->whereIn('section', ['personal-todos', 'sticky-notes'])->group(function (): void {
        Route::get('/', [PersonalWorkspaceController::class, 'index'])->name('personal.index');
        Route::post('/', [PersonalWorkspaceController::class, 'store'])->name('personal.store');
        Route::get('{id}', [PersonalWorkspaceController::class, 'show'])->whereUuid('id')->name('personal.show');
        Route::match(['PUT', 'PATCH'], '{id}', [PersonalWorkspaceController::class, 'update'])->whereUuid('id')->name('personal.update');
        Route::delete('{id}', [PersonalWorkspaceController::class, 'destroy'])->whereUuid('id')->name('personal.destroy');
    });
    Route::get('/', [TasksController::class, 'index'])->name('index');
    Route::post('/', [TasksController::class, 'store'])->name('store');
    Route::prefix('{id}')->whereUuid('id')->group(function (): void {
        Route::get('/', [TasksController::class, 'show'])->name('show');
        Route::patch('/', [TasksController::class, 'update'])->name('update');
        Route::delete('/', [TasksController::class, 'destroy'])->name('destroy');
        foreach ([
            'pickup' => 'pickup', 'reassign' => 'reassign', 'change_status' => 'status', 'toggle_todo' => 'todo',
            'tick_milestone' => 'milestone', 'add_comment' => 'comment', 'raise_issue' => 'raiseIssue',
            'resolve_issue' => 'resolveIssue', 'log_time' => 'logTime', 'upload_attachment' => 'upload',
            'delete_attachment' => 'deleteAttachment',
        ] as $path => $method) {
            Route::post($path, [TasksController::class, $method])->name($path);
        }
        Route::post('{operation}_member', [TasksController::class, 'member'])->whereIn('operation', ['add', 'remove'])->name('member');
        Route::get('attachments/{attachment}/download', [TasksController::class, 'download'])->whereUuid('attachment')->name('attachments.download');
    });
});

Route::prefix('api/v1/bulk')->middleware('auth')->name('api.bulk.')->group(function (): void {
    Route::apiResource('batches', BulkBatchesController::class)->parameters(['batches' => 'id']);
    Route::post('batches/{id}/preview', [BulkBatchesController::class, 'preview'])->whereUuid('id')->name('preview');
    Route::post('batches/{id}/commit', [BulkBatchesController::class, 'commit'])->whereUuid('id')->name('commit');
    Route::get('batches/{id}/run_detail', [BulkBatchesController::class, 'runDetail'])->whereUuid('id')->name('run');
});

Route::prefix('api/v1/notifications')->middleware('auth')->name('api.notifications.')->group(function (): void {
    Route::get('/', [NotificationsController::class, 'index'])->name('index');
    Route::get('unread_count', [NotificationsController::class, 'unread'])->name('unread');
    Route::post('mark_all_read', [NotificationsController::class, 'readAll'])->name('readAll');
    Route::get('{id}', [NotificationsController::class, 'show'])->whereUuid('id')->name('show');
    Route::post('{id}/mark_read', [NotificationsController::class, 'read'])->whereUuid('id')->name('read');
});

Route::prefix('api/v1/reports')->middleware('auth')->name('api.reports.')->group(function (): void {
    Route::get('dashboard/office', [ReportsController::class, 'office'])->name('office');
    Route::get('dashboard/my', [ReportsController::class, 'mine'])->name('mine');
    Route::get('{name}', [ReportsController::class, 'report'])->whereIn('name', array_keys(PracticeReports::LABELS))->name('report');
});
