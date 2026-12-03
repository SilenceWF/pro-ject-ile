<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimeController;
use App\Http\Controllers\WikiController;
use Illuminate\Support\Facades\Route;

Route::get('/brand/logo', [BrandController::class, 'logo'])->name('brand.logo');
Route::get('/brand/favicon', [BrandController::class, 'favicon'])->name('brand.favicon');
Route::post('/locale', [AuthController::class, 'locale'])->name('locale');
Route::post('/theme', [AuthController::class, 'theme'])->name('theme');

// First run: no company pack installed yet.
Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'install'])->name('setup.install');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/auth/microsoft', [AuthController::class, 'redirectToMicrosoft'])->name('auth.microsoft');
    Route::get('/auth/microsoft/callback', [AuthController::class, 'microsoftCallback']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [HomeController::class, 'home'])->name('home');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');

    // Requests (process engine)
    Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/{process}/new', [RequestController::class, 'create'])->name('requests.create');
    Route::post('/requests/{process}', [RequestController::class, 'store'])->name('requests.store');
    Route::get('/requests/{process}/coordination', [RequestController::class, 'coordination'])->name('requests.coordination');
    Route::get('/requests/{process}/export.xlsx', [RequestController::class, 'excel'])->name('requests.excel');
    Route::post('/request/{project:key}/team', [RequestController::class, 'team'])->name('requests.team');
    Route::post('/request/{project:key}/stage', [RequestController::class, 'stage'])->name('requests.stage');
    Route::post('/request/{project:key}/complete', [RequestController::class, 'complete'])->name('requests.complete');
    Route::post('/request/{project:key}/decision', [RequestController::class, 'decision'])->name('requests.decision');
    Route::post('/request/{project:key}/info', [RequestController::class, 'info'])->name('requests.info');
    Route::post('/request/{project:key}/reply', [RequestController::class, 'reply'])->name('requests.reply');
    Route::post('/request/{project:key}/close', [RequestController::class, 'close'])->name('requests.close');
    Route::get('/request/{project:key}/record.pdf', [RequestController::class, 'record'])->name('requests.record');

    // Projects
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project:key}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project:key}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('/projects/{project:key}', [ProjectController::class, 'update'])->name('projects.update');
    Route::patch('/projects/{project:key}/next', [ProjectController::class, 'nextAction'])->name('projects.next');
    Route::post('/projects/{project:key}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::delete('/projects/{project:key}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('/projects/{project:key}/members', [ProjectController::class, 'addMember'])->name('projects.members.store');
    Route::delete('/projects/{project:key}/members/{member}', [ProjectController::class, 'removeMember'])->name('projects.members.destroy');
    Route::post('/projects/{project:key}/statuses', [StatusController::class, 'store'])->name('projects.statuses.store');
    Route::put('/projects/{project:key}/statuses/{status}', [StatusController::class, 'update'])->name('projects.statuses.update');
    Route::post('/projects/{project:key}/statuses/{status}/move', [StatusController::class, 'reorder'])->name('projects.statuses.move');
    Route::delete('/projects/{project:key}/statuses/{status}', [StatusController::class, 'destroy'])->name('projects.statuses.destroy');
    Route::get('/projects/{project:key}/export.xlsx', [ExportController::class, 'projectExcel'])->name('projects.export.excel');
    Route::get('/projects/{project:key}/export.pdf', [ExportController::class, 'projectPdf'])->name('projects.export.pdf');
    Route::post('/projects/{project:key}/comments', [TaskController::class, 'commentProject'])->name('projects.comments.store');
    Route::post('/projects/{project:key}/attachments', [TaskController::class, 'attachProject'])->name('projects.attachments.store');

    // Tasks
    // Wiki
    Route::get('/wiki', [WikiController::class, 'index'])->name('wiki.index');
    Route::get('/wiki/search', [WikiController::class, 'search'])->name('wiki.search');
    Route::get('/wiki/titles.json', [WikiController::class, 'titles'])->name('wiki.titles');
    Route::get('/wiki/files/{file}', [WikiController::class, 'file'])->name('wiki.file');
    Route::delete('/wiki/files/{file}', [WikiController::class, 'deleteFile'])->name('wiki.file.destroy');
    Route::get('/wiki/{space}', [WikiController::class, 'space'])->name('wiki.space');
    Route::get('/wiki/{space}/new', [WikiController::class, 'create'])->name('wiki.create');
    Route::post('/wiki/{space}/pages', [WikiController::class, 'store'])->name('wiki.store');
    Route::post('/wiki/{space}/files', [WikiController::class, 'upload'])->name('wiki.upload');
    Route::get('/wiki/{space}/trash', [WikiController::class, 'trash'])->name('wiki.trash');
    Route::post('/wiki/{space}/trash/{id}', [WikiController::class, 'untrash'])->whereNumber('id')->name('wiki.untrash');
    Route::delete('/wiki/{space}/trash/{id}', [WikiController::class, 'purge'])->whereNumber('id')->name('wiki.purge');
    Route::get('/wiki/{space}/{slug}', [WikiController::class, 'page'])->name('wiki.page');
    Route::get('/wiki/{space}/{slug}/edit', [WikiController::class, 'edit'])->name('wiki.edit');
    Route::put('/wiki/{space}/{slug}', [WikiController::class, 'update'])->name('wiki.update');
    Route::delete('/wiki/{space}/{slug}', [WikiController::class, 'destroy'])->name('wiki.destroy');
    Route::post('/wiki/{space}/{slug}/move', [WikiController::class, 'move'])->name('wiki.move');
    Route::get('/wiki/{space}/{slug}/history', [WikiController::class, 'history'])->name('wiki.history');
    Route::get('/wiki/{space}/{slug}/history/{number}', [WikiController::class, 'revision'])->whereNumber('number')->name('wiki.revision');
    Route::post('/wiki/{space}/{slug}/history/{number}/restore', [WikiController::class, 'restore'])->whereNumber('number')->name('wiki.restore');
    Route::get('/wiki/{space}/{slug}/compare', [WikiController::class, 'compare'])->name('wiki.compare');
    Route::get('/wiki/{space}/{slug}/pdf', [WikiController::class, 'pdf'])->name('wiki.pdf');
    Route::post('/wiki/{space}/{slug}/comments', [WikiController::class, 'comment'])->name('wiki.comments.store');

    // Time tracking
    Route::get('/time', [TimeController::class, 'sheet'])->name('time.index');
    Route::put('/time/cell', [TimeController::class, 'cell'])->name('time.cell');
    Route::get('/time/export.xlsx', [TimeController::class, 'export'])->name('time.export');
    Route::post('/timer/stop', [TimeController::class, 'stop'])->name('time.stop');
    Route::post('/tasks/{task}/timer', [TimeController::class, 'start'])->name('time.start');
    Route::post('/tasks/{task}/time', [TimeController::class, 'store'])->name('time.store');
    Route::patch('/time/{entry}', [TimeController::class, 'update'])->name('time.update');
    Route::delete('/time/{entry}', [TimeController::class, 'destroy'])->name('time.destroy');
    Route::get('/projects/{project:key}/time.xlsx', [ExportController::class, 'projectTime'])->name('projects.export.time');

    Route::post('/projects/{project:key}/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('/tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('/tasks/{task}/dependencies', [TaskController::class, 'addDependency'])->name('tasks.dependencies.store');
    Route::delete('/tasks/{task}/dependencies/{other}', [TaskController::class, 'removeDependency'])->name('tasks.dependencies.destroy');
    Route::post('/tasks/{task}/checklist', [TaskController::class, 'addChecklist'])->name('tasks.checklist.store');
    Route::patch('/tasks/{task}/checklist/{item}', [TaskController::class, 'toggleChecklist'])->name('tasks.checklist.toggle');
    Route::delete('/tasks/{task}/checklist/{item}', [TaskController::class, 'removeChecklist'])->name('tasks.checklist.destroy');
    Route::post('/tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comments.store');
    Route::post('/tasks/{task}/attachments', [TaskController::class, 'attach'])->name('tasks.attachments.store');
    Route::delete('/comments/{comment}', [TaskController::class, 'deleteComment'])->name('comments.destroy');
    Route::get('/attachments/{attachment}', [TaskController::class, 'download'])->name('attachments.show');
    Route::delete('/attachments/{attachment}', [TaskController::class, 'deleteAttachment'])->name('attachments.destroy');

    // Admins and auditors read; only admins change.
    Route::prefix('admin')->name('admin.')->middleware('role:admin,auditor')->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/audit', [Admin\AuditController::class, 'index'])->name('audit');
        Route::get('/overview.xlsx', [ExportController::class, 'overview'])->name('export.overview');

        Route::middleware('role:admin')->group(function () {
            Route::get('/time.xlsx', [ExportController::class, 'adminTime'])->name('export.time');
            Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::get('/users/import', [Admin\ImportController::class, 'show'])->name('import');
            Route::post('/users/import', [Admin\ImportController::class, 'upload'])->name('import.upload');
            Route::post('/users/import/apply', [Admin\ImportController::class, 'apply'])->name('import.apply');
            Route::get('/users/import/template', [Admin\ImportController::class, 'template'])->name('import.template');
            Route::get('/users/create', [Admin\UserController::class, 'create'])->name('users.create');
            Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [Admin\UserController::class, 'edit'])->name('users.edit');
            Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');

            Route::get('/processes', [Admin\ProcessController::class, 'index'])->name('processes.index');
            Route::get('/processes/create', [Admin\ProcessBuilderController::class, 'create'])->name('processes.create');
            Route::post('/processes', [Admin\ProcessBuilderController::class, 'store'])->name('processes.store');
            Route::get('/processes/{process}/builder', [Admin\ProcessBuilderController::class, 'edit'])->name('processes.builder');
            Route::put('/processes/{process}/draft', [Admin\ProcessBuilderController::class, 'save'])->name('processes.draft');
            Route::delete('/processes/{process}/draft', [Admin\ProcessBuilderController::class, 'discard'])->name('processes.discard');
            Route::post('/processes/{process}/preview', [Admin\ProcessBuilderController::class, 'preview'])->name('processes.preview');
            Route::post('/processes/{process}/publish', [Admin\ProcessBuilderController::class, 'publish'])->name('processes.publish');
            Route::delete('/processes/{process}', [Admin\ProcessBuilderController::class, 'destroy'])->name('processes.destroy');
            Route::get('/processes/{process}', [Admin\ProcessController::class, 'show'])->name('processes.show');
            Route::post('/processes/{process}/coordinators', [Admin\ProcessController::class, 'coordinators'])->name('processes.coordinators');
            Route::post('/processes/{process}/toggle', [Admin\ProcessController::class, 'toggle'])->name('processes.toggle');
            Route::post('/processes/{process}/tasks', [Admin\ProcessController::class, 'tasks'])->name('processes.tasks');
            Route::post('/processes/{process}/upload', [Admin\ProcessController::class, 'upload'])->name('processes.upload');
            Route::get('/processes/{process}/download', [Admin\ProcessController::class, 'download'])->name('processes.download');

            Route::get('/wiki', [Admin\WikiSpaceController::class, 'index'])->name('wiki.index');
            Route::post('/wiki', [Admin\WikiSpaceController::class, 'store'])->name('wiki.store');
            Route::get('/wiki/{space}', [Admin\WikiSpaceController::class, 'edit'])->name('wiki.edit');
            Route::put('/wiki/{space}', [Admin\WikiSpaceController::class, 'update'])->name('wiki.update');
            Route::delete('/wiki/{space}', [Admin\WikiSpaceController::class, 'destroy'])->name('wiki.destroy');

            Route::get('/departments', [Admin\DepartmentController::class, 'index'])->name('departments.index');
            Route::post('/departments', [Admin\DepartmentController::class, 'store'])->name('departments.store');
            Route::put('/departments/{department}', [Admin\DepartmentController::class, 'update'])->name('departments.update');
            Route::delete('/departments/{department}', [Admin\DepartmentController::class, 'destroy'])->name('departments.destroy');

            Route::get('/settings', [Admin\SettingsController::class, 'index'])->name('settings');
            Route::post('/settings/logo', [Admin\SettingsController::class, 'logo'])->name('settings.logo');
            Route::delete('/settings/logo', [Admin\SettingsController::class, 'logoRemove'])->name('settings.logo.remove');
            Route::post('/settings/favicon', [Admin\SettingsController::class, 'favicon'])->name('settings.favicon');
            Route::delete('/settings/favicon', [Admin\SettingsController::class, 'faviconRemove'])->name('settings.favicon.remove');
            Route::post('/settings/mail', [Admin\SettingsController::class, 'mailToggle'])->name('settings.mail');
            Route::post('/settings/mail/test', [Admin\SettingsController::class, 'mailTest'])->name('settings.mail.test');
            Route::post('/settings/digest', [Admin\SettingsController::class, 'digest'])->name('settings.digest');
            Route::post('/settings/time', [Admin\SettingsController::class, 'time'])->name('settings.time');
            Route::post('/settings/pack', [Admin\SettingsController::class, 'packUpload'])->name('settings.pack');

            Route::get('/entra', [Admin\EntraController::class, 'pending'])->name('entra.pending');
            Route::post('/entra/approve', [Admin\EntraController::class, 'approve'])->name('entra.approve');
            Route::post('/entra/ignore', [Admin\EntraController::class, 'ignore'])->name('entra.ignore');
            Route::post('/entra/{candidate}/restore', [Admin\EntraController::class, 'restore'])->name('entra.restore');
            Route::post('/entra/settings', [Admin\EntraController::class, 'settings'])->name('entra.settings');
            Route::post('/entra/run', [Admin\EntraController::class, 'run'])->name('entra.run');
        });
    });
});
