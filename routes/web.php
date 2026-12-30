<?php

use App\Http\Controllers\Admin\AccessLinkController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InspectionRuleController;
use App\Http\Controllers\Admin\JuknisVersionController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\SubmissionController as AdminSubmissionController;
use App\Http\Controllers\Public\SubmissionController as PublicSubmissionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('public.home');
})->name('home');

Route::prefix('pengajuan')->name('submissions.')->group(function (): void {
    Route::get('/', [PublicSubmissionController::class, 'create'])->name('create');
    Route::post('/', [PublicSubmissionController::class, 'store'])
        ->middleware('throttle:student-submit')
        ->name('store');
    Route::get('berhasil', [PublicSubmissionController::class, 'receipt'])
        ->middleware('throttle:student-portal')
        ->name('receipt');
});

Route::prefix('akses-laporan')
    ->name('submissions.access.')
    ->group(function (): void {
        Route::get('/', [PublicSubmissionController::class, 'accessForm'])
            ->middleware('throttle:student-portal')
            ->name('create');
        Route::post('/', [PublicSubmissionController::class, 'accessRedirect'])
            ->middleware('throttle:student-access-lookup')
            ->name('store');
    });

Route::prefix('laporan/{token}')
    ->name('submissions.')
    ->where(['token' => '[A-Za-z0-9_-]+'])
    ->group(function (): void {
        Route::get('/', [PublicSubmissionController::class, 'portal'])
            ->middleware('throttle:student-portal')
            ->name('portal');
        Route::post('revisi', [PublicSubmissionController::class, 'storeRevision'])
            ->middleware('throttle:student-revision')
            ->name('revisions.store');
        Route::get('versi/{versionNumber}/docx', [PublicSubmissionController::class, 'downloadVersion'])
            ->whereNumber('versionNumber')
            ->middleware('throttle:student-download')
            ->name('versions.download');
        Route::get('versi/{versionNumber}/pdf/{pdfReport}', [PublicSubmissionController::class, 'downloadPdf'])
            ->whereNumber(['versionNumber', 'pdfReport'])
            ->middleware('throttle:student-download')
            ->name('versions.pdf.download');
    });

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('login', [AuthController::class, 'create'])->name('login');
        Route::post('login', [AuthController::class, 'store'])->name('login.store');
    });

    Route::middleware('auth')->group(function (): void {
        Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('index');
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('statistik', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::post('logout', [AuthController::class, 'destroy'])->name('logout');

        Route::prefix('notifikasi')->name('notifications.')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::post('read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
            Route::post('{notification}/read', [NotificationController::class, 'markAsRead'])
                ->whereNumber('notification')
                ->name('read');
        });

        Route::prefix('juknis')->name('juknis.')->group(function (): void {
            Route::get('/', [JuknisVersionController::class, 'index'])->name('index');
            Route::get('create', [JuknisVersionController::class, 'create'])->name('create');
            Route::post('/', [JuknisVersionController::class, 'store'])->name('store');

            Route::prefix('{juknisVersion}')->whereNumber('juknisVersion')->group(function (): void {
                Route::get('/', [JuknisVersionController::class, 'show'])->name('show');
                Route::get('edit', [JuknisVersionController::class, 'edit'])->name('edit');
                Route::put('/', [JuknisVersionController::class, 'update'])->name('update');
                Route::delete('/', [JuknisVersionController::class, 'destroy'])->name('destroy');
                Route::get('document', [JuknisVersionController::class, 'downloadDocument'])->name('document');
                Route::post('activate', [JuknisVersionController::class, 'activate'])->name('activate');
                Route::post('duplicate', [JuknisVersionController::class, 'duplicate'])->name('duplicate');
                Route::post('unlock', [JuknisVersionController::class, 'unlock'])->name('unlock');
                Route::post('lock', [JuknisVersionController::class, 'lock'])->name('lock');

                Route::prefix('rules')->name('rules.')->scopeBindings()->group(function (): void {
                    Route::get('create', [InspectionRuleController::class, 'create'])->name('create');
                    Route::post('/', [InspectionRuleController::class, 'store'])->name('store');
                    Route::get('{rule}/edit', [InspectionRuleController::class, 'edit'])->whereNumber('rule')->name('edit');
                    Route::put('{rule}', [InspectionRuleController::class, 'update'])->whereNumber('rule')->name('update');
                    Route::delete('{rule}', [InspectionRuleController::class, 'destroy'])->whereNumber('rule')->name('destroy');
                });
            });
        });

        Route::prefix('pengajuan')->name('submissions.')->group(function (): void {
            Route::get('/', [AdminSubmissionController::class, 'index'])->name('index');

            Route::prefix('{submission}')->whereNumber('submission')->scopeBindings()->group(function (): void {
                Route::get('/', [AdminSubmissionController::class, 'show'])->name('show');
                Route::delete('/', [AdminSubmissionController::class, 'destroy'])->name('destroy');
                Route::post('approve', [AdminSubmissionController::class, 'approve'])->name('approve');
                Route::post('reopen', [AdminSubmissionController::class, 'reopen'])->name('reopen');
                Route::get('versi/{reportVersion}/docx', [AdminSubmissionController::class, 'downloadVersion'])
                    ->whereNumber('reportVersion')
                    ->name('versions.download');
                Route::post('versi/{reportVersion}/komentar', [AdminSubmissionController::class, 'storeComment'])
                    ->whereNumber('reportVersion')
                    ->name('comments.store');
                Route::post('versi/{reportVersion}/run/{inspectionRun}/pdf', [AdminSubmissionController::class, 'generatePdf'])
                    ->whereNumber(['reportVersion', 'inspectionRun'])
                    ->name('runs.pdf.store');
                Route::get('versi/{reportVersion}/run/{inspectionRun}/pdf/{pdfReport}', [AdminSubmissionController::class, 'downloadPdf'])
                    ->whereNumber(['reportVersion', 'inspectionRun', 'pdfReport'])
                    ->name('runs.pdf.download');
            });
        });
        Route::prefix('tautan-privat')->name('access-links.')->group(function (): void {
            Route::get('/', [AccessLinkController::class, 'index'])->name('index');
            Route::post('{submission}/regenerate', [AccessLinkController::class, 'regenerate'])
                ->whereNumber('submission')
                ->name('regenerate');
        });
    });
});