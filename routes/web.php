<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\PhotoboothController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\StripCategoryController;
use App\Http\Controllers\StripDesignerController;
use App\Http\Controllers\StripTemplateController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingPageController::class, 'index'])->name('home');
Route::get('/landing-preview', [LandingPageController::class, 'preview'])->name('landing.preview');

Route::prefix('shared/sessions/{photoboothSession}/{token}')
    ->name('shared.sessions.')
    ->group(function () {
        Route::get('/', [PhotoboothController::class, 'publicDownload'])->name('show');
        Route::get('/composition', [PhotoboothController::class, 'publicComposition'])->name('composition');
        Route::get('/photos/{photo}', [PhotoboothController::class, 'publicPhoto'])->name('photos.show');
        Route::get('/archive', [PhotoboothController::class, 'publicArchive'])->name('archive');
    });

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'role:admin,staff'])
    ->get('/dashboard', function (Request $request) {
        return redirect()->route(
            $request->user()->isAdmin() ? 'admin.dashboard' : 'staff.dashboard',
        );
    })
    ->name('dashboard');

Route::middleware(['auth', 'role:admin,staff'])
    ->prefix('photobooth')
    ->name('photobooth.')
    ->group(function () {
        Route::get('/', [PhotoboothController::class, 'index'])->name('index');
        Route::get('/templates/{version}/overlay', [PhotoboothController::class, 'overlay'])->name('templates.overlay');
        Route::post('/sessions', [PhotoboothController::class, 'start'])->name('sessions.store');
        Route::get('/sessions/{photoboothSession}', [PhotoboothController::class, 'show'])->name('sessions.show');
        Route::post('/sessions/{photoboothSession}/photos', [PhotoboothController::class, 'storePhoto'])->name('sessions.photos.store');
        Route::post('/sessions/{photoboothSession}/photos/{photo}/edit', [PhotoboothController::class, 'editPhoto'])->name('sessions.photos.edit');
        Route::delete('/sessions/{photoboothSession}/photos/{photo}/edit', [PhotoboothController::class, 'revertPhotoEdit'])->name('sessions.photos.revert');
        Route::post('/sessions/{photoboothSession}/complete', [PhotoboothController::class, 'complete'])->name('sessions.complete');
        Route::get('/sessions/{photoboothSession}/preview', [PhotoboothController::class, 'preview'])->name('sessions.preview');
        Route::get('/sessions/{photoboothSession}/download', [PhotoboothController::class, 'download'])->name('sessions.download');
        Route::get('/photos/{photo}', [PhotoboothController::class, 'photo'])->name('photos.show');
        Route::get('/photos/{photo}/rendered', [PhotoboothController::class, 'renderedPhoto'])->name('photos.rendered');
    });

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('templates/detect-frames', [StripTemplateController::class, 'detectFrames'])->name('templates.detect-frames');
        Route::post('templates/{template}/detect-frames', [StripTemplateController::class, 'detectFrames'])->name('templates.frames.detect');
        Route::get('templates/designer/create', [StripDesignerController::class, 'create'])->name('templates.designer.create');
        Route::post('templates/designer', [StripDesignerController::class, 'store'])->name('templates.designer.store');
        Route::get('templates/{template}/designer', [StripDesignerController::class, 'edit'])->name('templates.designer.edit');
        Route::post('templates/{template}/designer', [StripDesignerController::class, 'update'])->name('templates.designer.update');
        Route::get('templates/{template}/designer/assets/{asset}', [StripDesignerController::class, 'asset'])->name('templates.designer.assets.show');
        Route::patch('templates/{template}/restore', [StripTemplateController::class, 'restore'])->name('templates.restore')->withTrashed();
        Route::post('templates/{template}/versions/{version}/restore', [StripTemplateController::class, 'restoreVersion'])->name('templates.versions.restore');
        Route::get('templates/{template}/versions/{version}/preview', [StripTemplateController::class, 'versionPreview'])->name('templates.versions.preview')->withTrashed();
        Route::resource('templates', StripTemplateController::class)->except('show');
        Route::get('templates/{template}', [StripTemplateController::class, 'show'])->name('templates.show')->withTrashed();
        Route::patch('templates/{template}/status', [StripTemplateController::class, 'status'])->name('templates.status');
        Route::patch('templates/{template}/default', [StripTemplateController::class, 'makeDefault'])->name('templates.default');
        Route::post('templates/{template}/duplicate', [StripTemplateController::class, 'duplicate'])->name('templates.duplicate');
        Route::get('templates/{template}/preview', [StripTemplateController::class, 'preview'])->name('templates.preview')->withTrashed();
        Route::resource('categories', StripCategoryController::class)->except('show');
        Route::get('/sessions', [PhotoboothController::class, 'history'])->name('sessions.index');
        Route::delete('/sessions/{photoboothSession}', [PhotoboothController::class, 'destroySession'])->name('sessions.destroy');
        Route::view('/staff', 'dashboard.placeholder', [
            'pageTitle' => 'Manajemen Staff',
            'pageDescription' => 'Kelola akun dan akses Staff.',
            'activeNavigation' => 'staff',
        ])->name('staff.index');
    });

Route::middleware(['auth', 'role:staff'])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () {
        Route::get('/dashboard', [StaffDashboardController::class, 'index'])->name('dashboard');
        Route::post('templates/detect-frames', [StripTemplateController::class, 'detectFrames'])->name('templates.detect-frames');
        Route::post('templates/{template}/detect-frames', [StripTemplateController::class, 'detectFrames'])->name('templates.frames.detect');
        Route::get('templates/designer/create', [StripDesignerController::class, 'create'])->name('templates.designer.create');
        Route::post('templates/designer', [StripDesignerController::class, 'store'])->name('templates.designer.store');
        Route::get('templates/{template}/designer', [StripDesignerController::class, 'edit'])->name('templates.designer.edit');
        Route::post('templates/{template}/designer', [StripDesignerController::class, 'update'])->name('templates.designer.update');
        Route::get('templates/{template}/designer/assets/{asset}', [StripDesignerController::class, 'asset'])->name('templates.designer.assets.show');
        Route::patch('templates/{template}/restore', [StripTemplateController::class, 'restore'])->name('templates.restore')->withTrashed();
        Route::post('templates/{template}/versions/{version}/restore', [StripTemplateController::class, 'restoreVersion'])->name('templates.versions.restore');
        Route::get('templates/{template}/versions/{version}/preview', [StripTemplateController::class, 'versionPreview'])->name('templates.versions.preview')->withTrashed();
        Route::resource('templates', StripTemplateController::class)->except('show');
        Route::get('templates/{template}', [StripTemplateController::class, 'show'])->name('templates.show')->withTrashed();
        Route::patch('templates/{template}/status', [StripTemplateController::class, 'status'])->name('templates.status');
        Route::patch('templates/{template}/default', [StripTemplateController::class, 'makeDefault'])->name('templates.default');
        Route::post('templates/{template}/duplicate', [StripTemplateController::class, 'duplicate'])->name('templates.duplicate');
        Route::get('templates/{template}/preview', [StripTemplateController::class, 'preview'])->name('templates.preview')->withTrashed();
        Route::resource('categories', StripCategoryController::class)->except('show');
        Route::get('/sessions', [PhotoboothController::class, 'history'])->name('sessions.index');
    });
