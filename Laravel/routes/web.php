<?php

use App\Http\Controllers\Api\AuthApiController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ExamCollectionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ExamController as AdminExamController;
use App\Http\Controllers\Admin\ExamFilterController;
use App\Http\Controllers\Admin\ExamTestController;
use App\Http\Controllers\Admin\ImageUploadController;
use App\Http\Controllers\Admin\PaymentPackageController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\SkillController;
use App\Http\Controllers\Admin\SkillImportController;
use App\Http\Controllers\Admin\SpeakingSubmissionController;
use App\Http\Controllers\Admin\WritingSubmissionController;


/*
|--------------------------------------------------------------------------
| Home Route
|--------------------------------------------------------------------------
*/

Route::get('/', [AuthController::class, 'home'])->name('home');

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

/*
|--------------------------------------------------------------------------
| Admin Routes (Role 0)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:1,2,3,4,5'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Image Upload for Editor
    Route::post('/upload-image', [ImageUploadController::class, 'upload'])->name('upload.image');

    // User management routes - only for Super Admin and Org Admin
    Route::middleware('role:1,2')->group(function () {
        Route::resource('users', UserController::class);
        Route::patch('users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggleStatus');
        Route::put('users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('users.permissions.update');

        Route::resource('students', StudentController::class);
        Route::patch('students/{student}/toggle-status', [StudentController::class, 'toggleStatus'])->name('students.toggleStatus');
        Route::post('students/{student}/restore', [StudentController::class, 'restore'])->name('students.restore');
        Route::delete('students/{student}/force-delete', [StudentController::class, 'forceDelete'])->name('students.forceDelete');

        // gói nạp cú
        Route::resource('payment-packages', PaymentPackageController::class);
        Route::get('payment-history', [PaymentPackageController::class, 'paymentHistory'])->name('payment-history');
        Route::patch('payment-packages/{paymentPackage}/toggle-status', [PaymentPackageController::class, 'toggleStatus'])->name('payment-packages.toggleStatus');

        // cấu hình bộ đề
        Route::resource('exam-collections', ExamCollectionController::class);
        Route::patch('exam-collections/{examCollection}/toggle-status', [ExamCollectionController::class, 'toggleStatus'])->name('exam-collections.toggleStatus');

        // cấu hình bộ lọc đề thi
        Route::resource('exam-filters', ExamFilterController::class);
        Route::patch(
            'exam-filters/{examFilter}/toggle-status',
            [ExamFilterController::class, 'toggleStatus']
        )->name('exam-filters.toggleStatus');
    });

    // Exam Management Routes
    Route::resource('exams', AdminExamController::class);
    Route::patch('exams/{exam}/toggle-active', [AdminExamController::class, 'toggleActive'])->name('exams.toggle-active');

    // Skills Management Routes (Independent)
    Route::get('skills/{skill}/import-template', [SkillImportController::class, 'template'])->name('skills.import-template');
    Route::post('skills/{skill}/import/preview', [SkillImportController::class, 'preview'])->name('skills.import.preview');
    Route::post('skills/{skill}/import/confirm', [SkillImportController::class, 'confirm'])->name('skills.import.confirm');
    Route::post('skills/{skill}/preview-current', [SkillController::class, 'previewCurrent'])->name('skills.preview-current');
    Route::resource('skills', SkillController::class);
    Route::patch('skills/{skill}/toggle-active', [SkillController::class, 'toggleActive'])->name('skills.toggle-active');
    Route::get('api/tests-by-exam', [SkillController::class, 'getTestsByExam'])->name('api.tests-by-exam');

    // Writing grading
    Route::get('writing-submissions', [WritingSubmissionController::class, 'index'])->name('writing-submissions.index');
    Route::get('writing-submissions/{writingSubmission}/edit', [WritingSubmissionController::class, 'edit'])->name('writing-submissions.edit');
    Route::put('writing-submissions/{writingSubmission}', [WritingSubmissionController::class, 'update'])->name('writing-submissions.update');

    // Speaking grading
    Route::get('speaking-submissions', [SpeakingSubmissionController::class, 'index'])->name('speaking-submissions.index');
    Route::get('speaking-submissions/{speakingSubmission}/edit', [SpeakingSubmissionController::class, 'edit'])->name('speaking-submissions.edit');
    Route::post('speaking-submissions/{speakingSubmission}/transcribe', [SpeakingSubmissionController::class, 'transcribe'])->name('speaking-submissions.transcribe');
    Route::put('speaking-submissions/{speakingSubmission}', [SpeakingSubmissionController::class, 'update'])->name('speaking-submissions.update');

    // Exam Test Management Routes
    Route::prefix('exams/{exam}')->name('exams.')->group(function () {
        Route::resource('tests', ExamTestController::class);
        Route::post('tests/{test}/duplicate', [ExamTestController::class, 'duplicate'])->name('tests.duplicate');
    });

    // Admin Settings (placeholder)
    Route::get('/settings', function () {
        return view('admin.settings.index');
    })->name('settings');
});

/*
|--------------------------------------------------------------------------
| Error Pages
|--------------------------------------------------------------------------
*/
Route::prefix('error')->group(function () {
    Route::get('/403', function () {
        return view('errors.403');
    })->name('error.403');

    Route::get('/404', function () {
        return view('errors.404');
    })->name('error.404');

    Route::get('/500', function () {
        return view('errors.500');
    })->name('error.500');
});

Route::get('/oauth/google/redirect', [AuthApiController::class, 'googleRedirect'])->name('oauth.google.redirect');
Route::get('/oauth/google/callback', [AuthApiController::class, 'googleCallback'])->name('oauth.google.callback');

Route::get('/oauth/facebook/redirect', [AuthApiController::class, 'facebookRedirect'])->name('oauth.facebook.redirect');
Route::get('/oauth/facebook/callback', [AuthApiController::class, 'facebookCallback'])->name('oauth.facebook.callback');
