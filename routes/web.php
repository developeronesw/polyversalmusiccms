<?php
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ControlController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');
Route::post('/setup', [SetupController::class, 'install'])->middleware('throttle:5,1')->name('setup.install');
Route::middleware('installed')->group(function () {
    Route::get('/', fn () => Inertia::render('Home'))->name('home');
    Route::get('/branding/logo', [ControlController::class,'logo']);
    Route::get('/login', [SessionController::class,'show'])->name('login');
    Route::post('/login', [SessionController::class,'store'])->middleware('throttle:6,1');
    Route::post('/logout', [SessionController::class,'destroy'])->middleware('auth');
    Route::prefix('admin')->middleware(['auth','staff'])->group(function () {
        Route::get('/', [ControlController::class,'dashboard']);
        Route::get('/settings', [ControlController::class,'settings'])->middleware('owner');
        Route::post('/settings', [ControlController::class,'saveSettings'])->middleware('owner');
        Route::get('/updates', [ControlController::class,'updates'])->middleware('owner');
        Route::post('/updates/check', [ControlController::class,'checkUpdates'])->middleware(['owner','throttle:6,1']);
    });
    Route::get('/artist', function () {
        abort_unless(in_array(auth()->user()->role,['artist','owner'],true),403);
        return Inertia::render('Dashboard',['artistOnly'=>true,'site'=>\App\Models\Setting::read('site',[])]);
    })->middleware('auth');
});
