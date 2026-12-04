<?php
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ControlController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\UserRolesController;
use App\Http\Controllers\EmailVerificationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');
Route::post('/setup', [SetupController::class, 'install'])->middleware('throttle:5,1')->name('setup.install');
Route::middleware('installed')->group(function () {
    Route::get('/', fn () => Inertia::render('Home',['site'=>\App\Models\Setting::read('site',[])]))->name('home');
    Route::get('/branding/logo', [ControlController::class,'logo']);
    Route::get('/branding/login-art', [ControlController::class,'loginArt']);
    Route::get('/login', [SessionController::class,'show'])->name('login');
    Route::post('/login', [SessionController::class,'store'])->middleware('throttle:6,1');
    Route::post('/logout', [SessionController::class,'destroy'])->middleware('auth');
    Route::get('/forgot-password',[PasswordController::class,'requestForm'])->name('password.request');
    Route::post('/forgot-password',[PasswordController::class,'send'])->middleware('throttle:4,10')->name('password.email');
    Route::get('/reset-password/{token}',[PasswordController::class,'resetForm'])->name('password.reset');
    Route::post('/reset-password',[PasswordController::class,'reset'])->middleware('throttle:6,10')->name('password.update');
    Route::get('/security',[SecurityController::class,'show'])->middleware(['auth','auth.session']);
    Route::post('/security/verify',[SecurityController::class,'verify'])->middleware(['auth','auth.session','throttle:6,1']);
    Route::get('/verify-email',[EmailVerificationController::class,'show'])->middleware('auth')->name('verification.notice');
    Route::post('/verify-email/send',[EmailVerificationController::class,'send'])->middleware(['auth','throttle:4,10'])->name('verification.send');
    Route::get('/verify-email/{id}/{hash}',[EmailVerificationController::class,'verify'])->middleware(['auth','signed:relative','throttle:6,1'])->name('verification.verify');
    Route::prefix('admin')->middleware(['auth','auth.session','staff','mfa'])->group(function () {
        Route::get('/', [ControlController::class,'dashboard']);
        Route::middleware('owner')->group(function(){
            Route::get('/users',[UserRolesController::class,'index']);
            Route::post('/users/{user}/roles',[UserRolesController::class,'update']);
        });
        Route::middleware('administrator')->group(function(){
            Route::get('/settings', [ControlController::class,'settings']);
            Route::post('/settings', [ControlController::class,'saveSettings']);
            Route::get('/updates', [ControlController::class,'updates']);
            Route::post('/updates/check', [ControlController::class,'checkUpdates'])->middleware('throttle:6,1');
            Route::post('/updates/stage', [ControlController::class,'stageUpdate'])->middleware('throttle:2,10');
        });
    });
    Route::get('/artist', function () {
        abort_unless(auth()->user()->hasAnyRole(['artist','producer','owner']),403);
        return Inertia::render('Dashboard',['artistOnly'=>true,'site'=>\App\Models\Setting::read('site',[])]);
    })->middleware(['auth','auth.session','mfa']);
});
