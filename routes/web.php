<?php
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ControlController;
use App\Http\Controllers\SecurityController;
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
    Route::get('/security',[SecurityController::class,'show'])->middleware('auth');
    Route::post('/security/verify',[SecurityController::class,'verify'])->middleware(['auth','throttle:6,1']);
    Route::prefix('admin')->middleware(['auth','staff','mfa'])->group(function () {
        Route::get('/', [ControlController::class,'dashboard']);
        Route::middleware('administrator')->group(function(){
            Route::get('/settings', [ControlController::class,'settings']);
            Route::post('/settings', [ControlController::class,'saveSettings']);
            Route::get('/updates', [ControlController::class,'updates']);
            Route::post('/updates/check', [ControlController::class,'checkUpdates'])->middleware('throttle:6,1');
        });
    });
    Route::get('/artist', function () {
        abort_unless(in_array(auth()->user()->role,['artist','owner'],true),403);
        return Inertia::render('Dashboard',['artistOnly'=>true,'site'=>\App\Models\Setting::read('site',[])]);
    })->middleware(['auth','mfa']);
});
