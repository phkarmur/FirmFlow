<?php

use App\Http\Controllers\Admin\AccountPagesController;
use App\Http\Controllers\Admin\BulkPagesController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\ReportPagesController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Frontend\ClientPagesController;
use App\Http\Controllers\Frontend\LandingController;
use App\Http\Controllers\Frontend\ServicePagesController;
use App\Http\Controllers\Frontend\TaskPagesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('dashboard.index');
Route::get('api/schema', fn () => response()->file(resource_path('openapi/firmflow.json'), [
    'Content-Type' => 'application/vnd.oai.openapi+json',
]))->name('api.schema');
Route::view('api/docs', 'api.documentation', ['renderer' => 'swagger'])->name('api.docs');
Route::view('api/redoc', 'api.documentation', ['renderer' => 'redoc'])->name('api.redoc');

Route::get('/favicon.ico', fn () => response()->noContent());

// The v1 API shares the web session and CSRF middleware.
require __DIR__.'/api.php';

Route::view('login', 'auth.login')->name('login');
Route::post('login', [SessionController::class, 'login'])->name('auth.login');
Route::view('forgot-password', 'auth.forgot-password')->name('auth.reset.request.form');
Route::post('forgot-password', [PasswordController::class, 'requestReset'])->name('auth.reset.request');
Route::get('reset-password', fn (Request $request) => response()
    ->view('auth.reset-password', [
        'uid' => is_string($request->query('uid')) ? $request->query('uid') : '',
        'token' => is_string($request->query('token')) ? $request->query('token') : '',
    ])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store'))->name('auth.reset.form');
Route::post('reset-password', [PasswordController::class, 'confirmReset'])->name('auth.reset.confirm');

Route::middleware('auth')->group(function (): void {
    Route::get('clients', [ClientPagesController::class, 'index'])->name('clients.index');
    Route::get('clients/new', [ClientPagesController::class, 'create'])->name('clients.create');
    Route::get('clients/groups', [ClientPagesController::class, 'groupsPage'])->name('clients.groups');
    Route::get('clients/{id}/reveal', [ClientPagesController::class, 'reveal'])->whereUuid('id')->name('clients.reveal');
    Route::get('clients/{id}/delete', [ClientPagesController::class, 'deletePage'])->whereUuid('id')->name('clients.delete');
    Route::get('clients/{id}', [ClientPagesController::class, 'show'])->whereUuid('id')->name('clients.show');
    Route::get('clients/{id}/edit', [ClientPagesController::class, 'edit'])->whereUuid('id')->name('clients.edit');
    Route::get('services', [ServicePagesController::class, 'index'])->name('services.index');
    Route::get('services/calendar', [ServicePagesController::class, 'calendar'])->name('services.calendar');
    Route::get('services/task-types/{id}', [ServicePagesController::class, 'taskType'])->whereUuid('id')->name('services.task-type');
    Route::get('services/{section}/new', [ServicePagesController::class, 'edit'])->name('services.new');
    Route::get('services/{section}/{id}/edit', [ServicePagesController::class, 'edit'])->whereUuid('id')->name('services.edit');
    Route::get('tasks', [TaskPagesController::class, 'index'])->name('tasks.index');
    Route::get('tasks/new', [TaskPagesController::class, 'create'])->name('tasks.create');
    Route::get('tasks/{id}', [TaskPagesController::class, 'show'])->whereUuid('id')->name('tasks.show');
    Route::get('tasks/{id}/print', [TaskPagesController::class, 'printable'])->whereUuid('id')->name('tasks.print');
    Route::get('batches', [BulkPagesController::class, 'index'])->name('batches.index');
    Route::get('batches/new', [BulkPagesController::class, 'create'])->name('batches.create');
    Route::get('batches/{id}', [BulkPagesController::class, 'show'])->whereUuid('id')->name('batches.show');
    Route::get('batches/{id}/runs/{run}', [BulkPagesController::class, 'run'])->whereUuid(['id', 'run'])->name('batches.run');
    Route::get('team', [AccountPagesController::class, 'team'])->name('team.index');
    Route::get('team/{id}/edit', [AccountPagesController::class, 'edit'])->name('team.edit');
    Route::get('settings', [AccountPagesController::class, 'settings'])->name('settings.index');
    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('profile/password', [PasswordController::class, 'change'])->name('profile.password');
    Route::get('admin', [OperationsController::class, 'index'])->name('admin.index');
    Route::get('admin/schedules/{job}', [OperationsController::class, 'editSchedule'])->name('admin.schedules.edit');
    Route::put('admin/schedules/{job}', [OperationsController::class, 'saveSchedule'])->name('admin.schedules.update');
    Route::get('admin/groups/new', [OperationsController::class, 'editGroup'])->name('admin.groups.create');
    Route::get('admin/groups/{group}', [OperationsController::class, 'editGroup'])->whereUuid('group')->name('admin.groups.edit');
    Route::post('admin/groups', [OperationsController::class, 'saveGroup'])->name('admin.groups.store');
    Route::put('admin/groups/{group}', [OperationsController::class, 'saveGroup'])->whereUuid('group')->name('admin.groups.update');
    Route::delete('admin/groups/{group}', [OperationsController::class, 'deleteGroup'])->whereUuid('group')->name('admin.groups.destroy');
    Route::get('reports', ReportPagesController::class)->name('reports.index');
    Route::view('change-password', 'auth.change-password')->name('auth.change.form');
    Route::post('change-password', [PasswordController::class, 'change'])->name('auth.change');
    Route::post('logout', [SessionController::class, 'logout'])->name('auth.logout');
});
