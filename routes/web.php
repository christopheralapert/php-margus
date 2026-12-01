<?php

use App\Http\Controllers\AccountLeafletController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\PreviewController;
use App\Http\Controllers\Admin\ProcedureController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Clinician\ClinicianController;
use App\Http\Controllers\Clinician\SharedLeafletController;
use App\Http\Controllers\OnlineLeafletController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WizardController;
use App\Http\Middleware\EnsureChatEnabled;
use App\Http\Middleware\SetClinicianPreviewLockDuration;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\UpdateLastActive;
use App\Http\Middleware\ValidateIntendedUrl;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function (Request $request) {
    $supported = config('app.supported_locales');
    $cookie = $request->cookie('locale');
    $locale = in_array($cookie, $supported, true)
        ? $cookie
        : ($request->getPreferredLanguage($supported) ?? 'et');

    return redirect()->route('home', ['locale' => $locale]);
});

foreach (['login', 'register', 'dashboard'] as $path) {
    Route::redirect('/'.$path, '/et/'.$path);
}

Route::prefix('{locale}')
    ->whereIn('locale', config('app.supported_locales'))
    ->middleware(SetLocale::class)
    ->group(function () {
        Route::get('/', [WizardController::class, 'home'])->name('home');
        Route::get('/privacy', PrivacyController::class)->name('privacy');
        Route::get('/l/{token}', SharedLeafletController::class)
            ->where('token', '_[A-Za-z0-9_-]{42}')
            ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, ValidateIntendedUrl::class])
            ->middleware('throttle:60,1')
            ->name('leaflet.shared');
        Route::get('/l/{combo}', OnlineLeafletController::class)->name('online.show');
        Route::get('/l/{combo}/personalize', [OnlineLeafletController::class, 'personalize'])->name('online.personalize');
        Route::get('/leaflet', [WizardController::class, 'procedures'])->name('wizard.procedures');
        Route::post('/leaflet', [WizardController::class, 'store'])->name('wizard.procedures.store');
        Route::get('/leaflet/details', [WizardController::class, 'details'])->name('wizard.details');
        Route::post('/leaflet/details', [WizardController::class, 'storeDetails'])->name('wizard.details.store');
        Route::get('/leaflet/preview', [WizardController::class, 'preview'])->name('wizard.preview');
        Route::post('/leaflet/pdf', [WizardController::class, 'pdf'])->name('leaflet.pdf');

        // Chat backend (T6.1): session CSRF protection remains in the web group.
        Route::post('/chat', ChatController::class)
            ->middleware([EnsureChatEnabled::class, 'throttle:chat'])
            ->name('chat.send');

        Route::view('/dashboard', 'dashboard')
            ->middleware(['auth', 'verified'])->name('dashboard');

        Route::middleware('auth')->group(function () {
            Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
        });

        // Account leaflets: verified users only, bound by UUID and checked by ownership policy.
        Route::prefix('account/leaflets')->middleware(['auth', 'verified', UpdateLastActive::class])->group(function () {
            Route::get('/', [AccountLeafletController::class, 'index'])->name('account.leaflets');
            Route::post('/', [AccountLeafletController::class, 'store'])->name('account.leaflets.store');
            Route::get('/{leaflet:uuid}/pdf', [AccountLeafletController::class, 'pdf'])->name('account.leaflets.pdf');
            Route::delete('/{leaflet:uuid}', [AccountLeafletController::class, 'destroy'])->name('account.leaflets.destroy');
        });

        require __DIR__.'/auth.php';

        Route::prefix('clinician')->name('clinician.')
            ->middleware(['auth', 'verified', 'can:admin'])
            ->group(function () {
                Route::get('/', [ClinicianController::class, 'create'])->name('create')->block();
                Route::get('/procedures', [ClinicianController::class, 'procedures'])->name('procedures')->middleware('throttle:60,1')->block();
                Route::get('/review', [ClinicianController::class, 'review'])->name('review')->block();
                Route::post('/review', [ClinicianController::class, 'update'])->name('update')->block();
                Route::post('/preview', [ClinicianController::class, 'preview'])->name('preview')->middleware(SetClinicianPreviewLockDuration::class)->block();
                Route::post('/approve', [ClinicianController::class, 'approve'])->name('approve')->block();
                Route::post('/pdf', [ClinicianController::class, 'pdf'])->name('pdf')->block();
            });

        // Admin catalogue (T4.1).
        Route::prefix('admin')->name('admin.')
            ->middleware(['auth', 'verified', 'can:admin'])
            ->group(function () {
                Route::get('/', [CategoryController::class, 'dashboard'])->name('dashboard');
                Route::resource('categories', CategoryController::class)->except('show');
                Route::resource('procedures', ProcedureController::class)->except('show');
                Route::get('procedures/{procedure}/preview.pdf', PreviewController::class)->name('procedures.preview');
                require __DIR__.'/admin-settings.php';
            });
    });
