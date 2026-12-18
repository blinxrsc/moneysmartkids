<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Kid\LearnController;
use App\Http\Controllers\Kid\WalletController;
use App\Http\Controllers\Parent\ChildController;
use App\Http\Controllers\Parent\DashboardController;
use App\Http\Controllers\Parent\RedemptionController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/pricing', [PublicController::class, 'pricing'])->name('pricing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
});
Route::post('/kid/login', [AuthController::class, 'kidLogin'])->middleware('throttle:10,1')->name('kid.login');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::post('/kid/logout', [AuthController::class, 'kidLogout'])->name('kid.logout');

Route::post('/payments/billplz/callback', [PaymentController::class, 'billplzCallback'])->name('payments.billplz.callback');

// ---- Parents -------------------------------------------------------------
Route::middleware(['auth', 'role:parent'])->prefix('parent')->name('parent.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/billing', [DashboardController::class, 'billing'])->name('billing');
    Route::post('/billing/checkout', [DashboardController::class, 'checkout'])->name('checkout');
    Route::post('/billing/cancel', [DashboardController::class, 'cancel'])->name('cancel');

    Route::post('/children', [ChildController::class, 'store'])->name('children.store');
    Route::get('/children/{child}', [ChildController::class, 'show'])->name('children.show');
    Route::delete('/children/{child}', [ChildController::class, 'destroy'])->name('children.destroy');
    Route::post('/children/{child}/code', [ChildController::class, 'newCode'])->name('children.code');
    Route::post('/children/{child}/play', [ChildController::class, 'play'])->name('children.play');
    Route::post('/children/{child}/chores', [ChildController::class, 'addChore'])->name('chores.store');
    Route::post('/chores/{chore}/confirm', [ChildController::class, 'confirmChore'])->name('chores.confirm');
    Route::post('/missions/{progress}', [ChildController::class, 'confirmMission'])->name('missions.confirm');

    Route::post('/redemptions/{redemption}/approve', [RedemptionController::class, 'approve'])->name('redemptions.approve');
    Route::post('/redemptions/{redemption}/decline', [RedemptionController::class, 'decline'])->name('redemptions.decline');
});

Route::middleware('auth')->group(function () {
    Route::get('/payments/simulated/{payment}/{plan}', [PaymentController::class, 'simulated'])->middleware('signed')->name('payments.simulated');
    Route::post('/payments/simulated/{payment}/{plan}', [PaymentController::class, 'simulatedConfirm'])->name('payments.simulated.confirm');
});

// ---- Kids (access-code session) -----------------------------------------
Route::middleware('kid')->prefix('kid')->name('kid.')->group(function () {
    Route::get('/', [LearnController::class, 'home'])->name('home');
    Route::get('/modules/{module:slug}', [LearnController::class, 'show'])->name('module');
    Route::post('/modules/{module}/lesson', [LearnController::class, 'lessonDone'])->name('module.lesson');
    Route::post('/modules/{module}/game', [LearnController::class, 'gameDone'])->name('module.game');
    Route::post('/modules/{module}/quiz', [LearnController::class, 'quiz'])->name('module.quiz');
    Route::post('/modules/{module}/mission', [LearnController::class, 'mission'])->name('module.mission');
    Route::post('/chores/{chore}/done', [LearnController::class, 'choreDone'])->name('chores.done');

    Route::get('/wallet', [WalletController::class, 'show'])->name('wallet');
    Route::post('/wallet/transfer', [WalletController::class, 'transfer'])->name('wallet.transfer');
    Route::post('/wallet/lock', [WalletController::class, 'lock'])->name('wallet.lock');
    Route::post('/wallet/locks/{lock}/break', [WalletController::class, 'breakLock'])->name('wallet.break');
    Route::post('/wallet/avatar', [WalletController::class, 'buyAvatar'])->name('wallet.avatar');

    Route::get('/rewards', [WalletController::class, 'rewards'])->name('rewards');
    Route::post('/rewards', [WalletController::class, 'redeem'])->name('rewards.store');
    Route::post('/rewards/{redemption}/cancel', [WalletController::class, 'cancel'])->name('rewards.cancel');
});

// ---- Admin ---------------------------------------------------------------
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/modules', [AdminController::class, 'modules'])->name('modules');
    Route::get('/modules/{module}', [AdminController::class, 'editModule'])->name('modules.edit');
    Route::put('/modules/{module}', [AdminController::class, 'updateModule'])->name('modules.update');
    Route::post('/modules/{module}/lessons', [AdminController::class, 'addLesson'])->name('lessons.store');
    Route::delete('/lessons/{lesson}', [AdminController::class, 'deleteLesson'])->name('lessons.destroy');
    Route::put('/modules/{module}/quiz', [AdminController::class, 'updateQuiz'])->name('quiz.update');
    Route::get('/redemptions', [AdminController::class, 'redemptions'])->name('redemptions');
    Route::post('/redemptions/{redemption}/fulfil', [AdminController::class, 'fulfil'])->name('redemptions.fulfil');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::put('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    Route::put('/plans/{plan}', [AdminController::class, 'updatePlan'])->name('plans.update');
    Route::post('/gold-price', [AdminController::class, 'goldPrice'])->name('gold');
    Route::get('/parents', [AdminController::class, 'parents'])->name('parents');
});
