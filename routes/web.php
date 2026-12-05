<?php
use App\Http\Controllers\SetupController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\ListenerController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\PublicCatalogController;
use App\Http\Controllers\PublicPreviewController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ControlController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\UserRolesController;
use App\Http\Controllers\EmailVerificationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');
Route::post('/setup', [SetupController::class, 'install'])->middleware('throttle:5,1,pv-setup-')->name('setup.install');
Route::middleware('installed')->group(function () {
    Route::get('/',[PublicCatalogController::class,'home'])->name('home');
    Route::get('/pages/{slug}',[WebsiteController::class,'show'])->where('slug','[a-z0-9-]+');
    Route::get('/videos',[VideoController::class,'publicIndex']);
    Route::get('/store',[\App\Http\Controllers\MerchController::class,'store']);
    Route::get('/store/{id}/image/{asset}',[\App\Http\Controllers\MerchController::class,'image'])->whereNumber(['id','asset']);
    Route::get('/beats',[PublicCatalogController::class,'beats']);
    Route::get('/music',[PublicCatalogController::class,'music']);
    Route::get('/music/{artist}/{slug}',[PublicCatalogController::class,'release'])->where(['artist'=>'[a-z0-9-]+','slug'=>'[a-z0-9-]+']);
    Route::get('/preview/{id}',[PublicPreviewController::class,'show'])->whereNumber('id')->middleware('throttle:120,1,pv-public-preview-');
    Route::get('/artists',[PublicCatalogController::class,'artists']);
    Route::get('/artists/{slug}',[PublicCatalogController::class,'show'])->where('slug','[a-z0-9-]+');
    Route::get('/artwork/{id}',[CatalogController::class,'publicArtwork'])->whereNumber('id');
    Route::get('/branding/logo', [ControlController::class,'logo']);
    Route::get('/branding/login-art', [ControlController::class,'loginArt']);
    Route::get('/register',[ListenerController::class,'create'])->middleware('guest');
    Route::post('/register',[ListenerController::class,'store'])->middleware(['guest','throttle:5,10,pv-register-']);
    Route::post('/playback/start',[\App\Http\Controllers\PlaybackController::class,'start'])->middleware('throttle:12,1,pv-play-start-');
    Route::post('/playback/progress',[\App\Http\Controllers\PlaybackController::class,'progress'])->middleware('throttle:30,1,pv-play-progress-');
    Route::post('/commerce/webhook',[\App\Http\Controllers\CommerceController::class,'webhook'])->middleware('throttle:120,1,pv-stripe-');
    Route::middleware(['auth','auth.session','mfa'])->group(function(){
        Route::get('/cart',[\App\Http\Controllers\MerchController::class,'cart']);
        Route::post('/cart',[\App\Http\Controllers\MerchController::class,'change'])->middleware('throttle:30,1,pv-cart-');
        Route::get('/commerce',[\App\Http\Controllers\CommerceController::class,'account']);
        Route::post('/commerce/unlock',[\App\Http\Controllers\CommerceController::class,'unlock'])->middleware('throttle:30,1,pv-unlock-');
        Route::post('/commerce/buy',[\App\Http\Controllers\CommerceController::class,'buy'])->middleware('throttle:15,1,pv-buy-');
        Route::post('/commerce/checkout',[\App\Http\Controllers\CommerceController::class,'checkout'])->middleware('throttle:5,10,pv-checkout-');
        Route::get('/commerce/return',[\App\Http\Controllers\CommerceController::class,'returned'])->middleware('throttle:20,1,pv-return-');
        Route::post('/commerce/portal',[\App\Http\Controllers\CommerceController::class,'portal'])->middleware('throttle:5,10,pv-portal-');
        Route::get('/stream/{id}',[\App\Http\Controllers\CommerceController::class,'stream'])->whereNumber('id')->middleware('throttle:120,1,pv-stream-');
        Route::get('/download/{id}',[\App\Http\Controllers\CommerceController::class,'download'])->whereNumber('id')->middleware('throttle:20,1,pv-download-');
    });
    Route::middleware(['auth','auth.session','mfa'])->group(function(){
        Route::get('/onboarding',[\App\Http\Controllers\LegalController::class,'applicant']);
        Route::post('/onboarding/claim',[\App\Http\Controllers\LegalController::class,'claim'])->middleware('throttle:5,10,pv-claim-');
    });
    foreach(['admin','onboarding'] as $prefix){
        Route::prefix($prefix.'/legal')->middleware(['auth','auth.session','mfa','throttle:15,1,pv-legal-'])->group(function(){
            Route::get('/{id}',[\App\Http\Controllers\LegalController::class,'show'])->whereNumber('id');
            Route::post('/{id}/documents',[\App\Http\Controllers\LegalController::class,'upload'])->whereNumber('id');
            Route::post('/{id}/documents/{doc}/download',[\App\Http\Controllers\LegalController::class,'download'])->whereNumber(['id','doc']);
            Route::post('/{id}/accept',[\App\Http\Controllers\LegalController::class,'accept'])->whereNumber('id');
            Route::post('/{id}/receipt',[\App\Http\Controllers\LegalController::class,'receipt'])->whereNumber('id');
        });
    }
    Route::get('/account',[ListenerController::class,'account'])->middleware(['auth','auth.session','mfa']);
    Route::post('/account',[ListenerController::class,'update'])->middleware(['auth','auth.session','mfa','throttle:10,1,pv-profile-']);
    Route::get('/login', [SessionController::class,'show'])->name('login');
    Route::post('/login', [SessionController::class,'store'])->middleware('throttle:6,1,pv-login-');
    Route::post('/logout', [SessionController::class,'destroy'])->middleware('auth');
    Route::get('/forgot-password',[PasswordController::class,'requestForm'])->name('password.request');
    Route::post('/forgot-password',[PasswordController::class,'send'])->middleware('throttle:4,10,pv-password-email-')->name('password.email');
    Route::get('/reset-password/{token}',[PasswordController::class,'resetForm'])->name('password.reset');
    Route::post('/reset-password',[PasswordController::class,'reset'])->middleware('throttle:6,10,pv-password-reset-')->name('password.update');
    Route::get('/security',[SecurityController::class,'show'])->middleware(['auth','auth.session']);
    Route::post('/security/verify',[SecurityController::class,'verify'])->middleware(['auth','auth.session','throttle:6,1,pv-mfa-']);
    Route::get('/verify-email',[EmailVerificationController::class,'show'])->middleware('auth')->name('verification.notice');
    Route::post('/verify-email/send',[EmailVerificationController::class,'send'])->middleware(['auth','throttle:4,10,pv-email-send-'])->name('verification.send');
    Route::get('/verify-email/{id}/{hash}',[EmailVerificationController::class,'verify'])->middleware(['auth','signed:relative','throttle:6,1,pv-email-verify-'])->name('verification.verify');
    Route::prefix('admin')->middleware(['auth','auth.session','staff','mfa'])->group(function () {
        Route::get('/', [ControlController::class,'dashboard']);
        Route::middleware('owner')->group(function(){
            Route::get('/royalties',[\App\Http\Controllers\RoyaltyController::class,'index']);
            Route::post('/royalties/{id}/post',[\App\Http\Controllers\RoyaltyController::class,'post'])->whereNumber('id')->middleware('throttle:6,1,pv-royalty-');
            Route::post('/royalties/{id}/reserve',[\App\Http\Controllers\RoyaltyController::class,'reserve'])->whereNumber('id')->middleware('throttle:6,1,pv-reserve-');
            Route::post('/royalties/payouts/{id}',[\App\Http\Controllers\RoyaltyController::class,'finish'])->whereUuid('id')->middleware('throttle:6,1,pv-payout-');
            Route::get('/analytics',[\App\Http\Controllers\PlaybackController::class,'report']);
            Route::get('/legal',[\App\Http\Controllers\LegalController::class,'index']);
            Route::post('/legal/invite',[\App\Http\Controllers\LegalController::class,'invite'])->middleware('throttle:5,10,pv-invite-');
            Route::post('/legal/ai',[\App\Http\Controllers\LegalController::class,'ai']);
            Route::post('/legal/{id}/revoke',[\App\Http\Controllers\LegalController::class,'revoke'])->whereNumber('id');
            Route::post('/legal/{id}/renew',[\App\Http\Controllers\LegalController::class,'renew'])->whereNumber('id')->middleware('throttle:5,10,pv-renew-');
            Route::post('/legal/{id}/approve',[\App\Http\Controllers\LegalController::class,'approve'])->whereNumber('id')->middleware('throttle:5,10,pv-approve-');
            Route::get('/audit',[ControlController::class,'audit']);
            Route::get('/users',[UserRolesController::class,'index']);
            Route::post('/users/{user}/roles',[UserRolesController::class,'update']);
        });
        Route::middleware('administrator')->group(function(){
            Route::get('/orders',[\App\Http\Controllers\MerchController::class,'orders']);
            Route::post('/orders/{id}/fulfill',[\App\Http\Controllers\MerchController::class,'fulfill'])->whereUuid('id');
            Route::get('/website',[WebsiteController::class,'index']);
            Route::post('/website',[WebsiteController::class,'save']);
            Route::post('/website/pages',[WebsiteController::class,'savePage']);
            Route::post('/website/pages/{id}',[WebsiteController::class,'savePage'])->whereNumber('id');
            Route::get('/settings', [ControlController::class,'settings']);
            Route::post('/settings', [ControlController::class,'saveSettings']);
            Route::get('/updates', [ControlController::class,'updates']);
            Route::post('/updates/check', [ControlController::class,'checkUpdates'])->middleware('throttle:6,1,pv-update-check-');
            Route::post('/updates/stage', [ControlController::class,'stageUpdate'])->middleware('throttle:2,10,pv-update-stage-');
            Route::post('/updates/activate',[ControlController::class,'requestActivation'])->middleware('throttle:3,10,pv-update-activate-');
        });
    });
    foreach (['admin','artist'] as $workspace) {
        Route::prefix($workspace.'/catalog')->middleware(['auth','auth.session','mfa'])->group(function(){
            Route::get('/',[CatalogController::class,'index']);
            Route::get('/merch',[\App\Http\Controllers\MerchController::class,'index']);
            Route::post('/merch',[\App\Http\Controllers\MerchController::class,'save']);
            Route::post('/merch/{id}',[\App\Http\Controllers\MerchController::class,'save'])->whereNumber('id');
            Route::get('/videos',[VideoController::class,'index']);
            Route::post('/videos',[VideoController::class,'save'])->middleware('throttle:20,1,pv-video-');
            Route::post('/videos/{id}',[VideoController::class,'save'])->whereNumber('id')->middleware('throttle:20,1,pv-video-');
            Route::post('/artists',[CatalogController::class,'saveArtist']);
            Route::post('/artists/{id}',[CatalogController::class,'saveArtist'])->whereNumber('id');
            Route::post('/artwork',[CatalogController::class,'uploadArtwork'])->middleware('throttle:20,1,pv-artwork-');
            Route::get('/artwork/{id}',[CatalogController::class,'privateArtwork'])->whereNumber('id');
            Route::post('/releases',[CatalogController::class,'saveRelease']);
            Route::post('/releases/import',[TrackController::class,'createAlbum'])->middleware('throttle:3,10,pv-album-create-');
            Route::post('/releases/{id}',[CatalogController::class,'saveRelease'])->whereNumber('id');
            Route::get('/releases/{id}/tracks',[TrackController::class,'index'])->whereNumber('id');
            Route::post('/releases/{id}/tracks',[TrackController::class,'upload'])->whereNumber('id')->middleware('throttle:20,1,pv-track-upload-');
            Route::post('/releases/{id}/tracks/import',[TrackController::class,'importAlbum'])->whereNumber('id')->middleware('throttle:3,10,pv-album-import-');
            Route::post('/releases/{id}/tracks/{trackId}/retry',[TrackController::class,'retry'])->whereNumber(['id','trackId'])->middleware('throttle:10,1,pv-track-retry-');
            Route::post('/releases/{id}/tracks/pricing',[TrackController::class,'pricing'])->whereNumber('id');
            Route::post('/releases/{id}/tracks/{trackId}/stream', [TrackController::class,'buildStream'])->whereNumber(['id','trackId'])->middleware('throttle:20,1,pv-build-stream-');
            Route::post('/releases/{id}/tracks/metadata',[TrackController::class,'applyMetadata'])->whereNumber('id')->middleware('throttle:10,1,pv-metadata-');
            Route::post('/releases/{id}/tracks/publication',[TrackController::class,'publication'])->whereNumber('id')->middleware('throttle:15,1,pv-publish-');
            Route::get('/releases/{id}/tracks/{trackId}/preview',[TrackController::class,'preview'])->whereNumber(['id','trackId']);
        });
    }
    Route::get('/artist/royalties',[\App\Http\Controllers\RoyaltyController::class,'index'])->middleware(['auth','auth.session','mfa']);
    Route::get('/artist/analytics',[\App\Http\Controllers\PlaybackController::class,'report'])->middleware(['auth','auth.session','mfa']);
    Route::get('/artist', function (\Illuminate\Http\Request $r) {
        abort_unless(auth()->user()->hasAnyRole(['artist','producer','owner']),403);
        $days=in_array((int)$r->query('days',30),[7,30,90],true)?(int)$r->query('days',30):30;
        return Inertia::render('Dashboard',['artistOnly'=>true,'site'=>\App\Models\Setting::read('site',[]),...\App\Services\WorkspaceOverview::read($r->user(),true,$days)]);
    })->middleware(['auth','auth.session','mfa']);
});
