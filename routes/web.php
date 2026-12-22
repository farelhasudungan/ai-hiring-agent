<?php

use App\Http\Controllers\AiSettingController;
use App\Http\Controllers\CandidateController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleFormConnectionController;
use App\Http\Controllers\GoogleFormWebhookController;
use App\Http\Controllers\JobPostingController;
use App\Http\Controllers\PdfIntakeController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\ScreeningController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SheetIntakeController;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

Route::get('/', function (): View {
    return view('welcome');
})->name('home');

Route::post('/webhooks/google-form', [GoogleFormWebhookController::class, 'store'])->middleware('throttle:google-form-webhook')->name('webhooks.google-form');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/signup', [RegistrationController::class, 'create'])->name('register');
    Route::post('/signup', [RegistrationController::class, 'store'])->middleware('throttle:registration')->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::resource('companies', CompanyController::class)->only(['create', 'store']);
    Route::resource('job-postings', JobPostingController::class);
    Route::get('/settings/ai', [AiSettingController::class, 'edit'])->name('settings.ai.edit');
    Route::post('/settings/ai', [AiSettingController::class, 'update'])->name('settings.ai.update');
    Route::delete('/settings/ai/{setting}', [AiSettingController::class, 'destroy'])->name('settings.ai.destroy');
    Route::patch('/settings/ai/default/order', [AiSettingController::class, 'reorderDefault'])->name('settings.ai.reorder-default');
    Route::patch('/settings/ai/{setting}/order', [AiSettingController::class, 'reorder'])->name('settings.ai.reorder');
    Route::post('/settings/ai/models', [AiSettingController::class, 'models'])->middleware('throttle:ai-connection-test')->name('settings.ai.models');
    Route::post('/settings/ai/test', [AiSettingController::class, 'test'])->middleware('throttle:ai-connection-test')->name('settings.ai.test');
    Route::post('job-postings/{jobPosting}/intake/pdf', [PdfIntakeController::class, 'store'])->name('job-postings.intake.pdf');
    Route::post('job-postings/{jobPosting}/intake/sheet', [SheetIntakeController::class, 'store'])->name('job-postings.intake.sheet');
    Route::post('job-postings/{jobPosting}/google-form', [GoogleFormConnectionController::class, 'store'])->name('job-postings.google-form.store');
    Route::delete('job-postings/{jobPosting}/google-form', [GoogleFormConnectionController::class, 'destroy'])->name('job-postings.google-form.destroy');
    Route::get('job-postings/{jobPosting}/candidates/{application}', [CandidateController::class, 'show'])->scopeBindings()->name('job-postings.candidates.show');
    Route::patch('job-postings/{jobPosting}/candidates/{application}/decision', [CandidateController::class, 'updateDecision'])->scopeBindings()->name('job-postings.candidates.decision');
    Route::get('job-postings/{jobPosting}/candidates/{application}/documents/{document}', [CandidateController::class, 'document'])->scopeBindings()->name('job-postings.candidates.documents.show');
    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::post('/chat', [ChatController::class, 'store'])->name('chat.store');
    Route::get('/chat/{conversation}', [ChatController::class, 'show'])->name('chat.show');
    Route::delete('/chat/{conversation}', [ChatController::class, 'destroy'])->name('chat.destroy');
    Route::post('/chat/{conversation}/messages', [ChatController::class, 'storeMessage'])->middleware('throttle:ai-chat')->name('chat.messages.store');
    Route::post('job-postings/{jobPosting}/screening', [ScreeningController::class, 'store'])->name('job-postings.screening.store');
});
