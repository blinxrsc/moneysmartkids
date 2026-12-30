<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\CentreController;
use App\Http\Controllers\Admin\ModuleBuilderController;
use App\Http\Controllers\Admin\PaymentReportController;
use App\Http\Controllers\Parent\BillingController;
use App\Http\Controllers\Manage\JourneyController;
use App\Http\Controllers\HomeActionController;
use App\Http\Controllers\LiveSessionController;
use App\Http\Controllers\Admin\LicencePackageController;
use App\Http\Controllers\Centre\DashboardController as CentreDashboardController;
use App\Http\Controllers\Manage\CohortController;
use App\Http\Controllers\Manage\StudentController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\Manage\TeacherController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboardController;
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
// URS Module 2 (FR-003): parents verify their email or phone first
Route::middleware(['auth', 'role:parent'])->prefix('verify')->name('verify.')->group(function () {
    Route::get('/', [VerificationController::class, 'show'])->name('show');
    Route::post('/send', [VerificationController::class, 'send'])->middleware('throttle:6,1')->name('send');
    Route::post('/confirm', [VerificationController::class, 'confirm'])->middleware('throttle:10,1')->name('confirm');
    Route::put('/phone', [VerificationController::class, 'updatePhone'])->name('phone');
});

Route::middleware(['auth', 'role:parent', 'contact.verified'])->prefix('parent')->name('parent.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/billing', [BillingController::class, 'index'])->name('billing');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('checkout');
    Route::post('/billing/subscriptions/{subscription}/cancel', [BillingController::class, 'cancel'])->name('subscriptions.cancel');
    Route::post('/billing/subscriptions/{subscription}/resume', [BillingController::class, 'resume'])->name('subscriptions.resume');
    Route::delete('/billing/cards/{card}', [BillingController::class, 'removeCard'])->name('cards.destroy');

    Route::post('/children', [ChildController::class, 'store'])->name('children.store');
    Route::get('/children/{child}', [ChildController::class, 'show'])->name('children.show');
    Route::put('/children/{child}', [ChildController::class, 'update'])->name('children.update');
    Route::delete('/children/{child}', [ChildController::class, 'destroy'])->name('children.destroy');
    Route::post('/children/{child}/code', [ChildController::class, 'newCode'])->name('children.code');
    Route::post('/children/{child}/play', [ChildController::class, 'play'])->name('children.play');
    Route::post('/children/{child}/chores', [ChildController::class, 'addChore'])->name('chores.store');
    Route::post('/chores/{chore}/confirm', [ChildController::class, 'confirmChore'])->name('chores.confirm');
    Route::post('/home-actions/{assignment}/verify', [HomeActionController::class, 'verify'])->name('home-actions.verify');
    Route::post('/home-actions/{assignment}/return', [HomeActionController::class, 'parentReturn'])->name('home-actions.return');

    Route::post('/redemptions/{redemption}/approve', [RedemptionController::class, 'approve'])->name('redemptions.approve');
    Route::post('/redemptions/{redemption}/decline', [RedemptionController::class, 'decline'])->name('redemptions.decline');
});

Route::middleware('auth')->group(function () {
    Route::get('/payments/simulated/{payment}', [PaymentController::class, 'simulated'])->middleware('signed')->name('payments.simulated');
    Route::post('/payments/simulated/{payment}', [PaymentController::class, 'simulatedConfirm'])->name('payments.simulated.confirm');
});

// ---- Kids (access-code session) -----------------------------------------
Route::middleware('kid')->prefix('kid')->name('kid.')->group(function () {
    Route::get('/', [LearnController::class, 'home'])->name('home');
    Route::get('/modules/{module:slug}', [LearnController::class, 'show'])->name('module');
    Route::post('/modules/{module}/lesson', [LearnController::class, 'lessonDone'])->name('module.lesson');
    Route::post('/modules/{module}/stories/{uid}', [LearnController::class, 'storyStep'])->middleware('throttle:120,1')->name('module.story');
    Route::post('/modules/{module}/game', [LearnController::class, 'gameDone'])->name('module.game');
    Route::post('/modules/{module}/quiz', [LearnController::class, 'quiz'])->name('module.quiz');
    Route::post('/home-actions/{assignment}/checklist', [HomeActionController::class, 'toggle'])->name('home-actions.toggle');
    Route::post('/home-actions/{assignment}/submit', [HomeActionController::class, 'submit'])->middleware('throttle:20,1')->name('home-actions.submit');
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
    Route::get('/redemptions', [AdminController::class, 'redemptions'])->name('redemptions');
    Route::post('/redemptions/{redemption}/fulfil', [AdminController::class, 'fulfil'])->name('redemptions.fulfil');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
    Route::put('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    Route::put('/plans/{plan}', [AdminController::class, 'updatePlan'])->name('plans.update');
    Route::post('/gold-price', [AdminController::class, 'goldPrice'])->name('gold');
    Route::get('/parents', [AdminController::class, 'parents'])->name('parents');
    Route::get('/payments', [PaymentReportController::class, 'index'])->name('payments');
    Route::get('/payments/export', [PaymentReportController::class, 'export'])->name('payments.export');
    Route::post('/payments/{payment}/mark-paid', [PaymentReportController::class, 'markPaid'])->name('payments.mark-paid');
});

// ---- Any signed-in user: change password (forced after a temporary password) ----
Route::middleware('auth')->group(function () {
    Route::get('/account/password', [AccountController::class, 'password'])->name('account.password');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');
});

// ---- URS Module 1: Centre & Cohort Management ------------------------------
// FR-001 (HQ): centres, licence period, status, owner, package, royalty split
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/centres', [CentreController::class, 'index'])->name('centres.index');
    Route::get('/centres/create', [CentreController::class, 'create'])->name('centres.create');
    Route::post('/centres', [CentreController::class, 'store'])->name('centres.store');
    Route::get('/centres/{centre}', [CentreController::class, 'show'])->name('centres.show');
    Route::get('/centres/{centre}/edit', [CentreController::class, 'edit'])->name('centres.edit');
    Route::put('/centres/{centre}', [CentreController::class, 'update'])->name('centres.update');
    Route::post('/centres/{centre}/status', [CentreController::class, 'updateStatus'])->name('centres.status');
    Route::post('/centres/{centre}/renew', [CentreController::class, 'renew'])->name('centres.renew');
    Route::post('/centres/{centre}/fees', [CentreController::class, 'issueFee'])->name('centres.fees.store');
    Route::post('/centres/{centre}/owner-password', [CentreController::class, 'resetOwnerPassword'])->name('centres.owner.password');
    Route::post('/licence-fees/{fee}/paid', [CentreController::class, 'markFeePaid'])->name('fees.paid');
    Route::post('/licence-fees/{fee}/cancel', [CentreController::class, 'cancelFee'])->name('fees.cancel');
    Route::get('/licence-packages', [LicencePackageController::class, 'index'])->name('packages.index');
    Route::post('/licence-packages', [LicencePackageController::class, 'store'])->name('packages.store');
    Route::put('/licence-packages/{package}', [LicencePackageController::class, 'update'])->name('packages.update');
});

// FR-001 (licensee): view own centre, licence, royalty; pay licence fees
Route::middleware(['auth', 'role:licensee'])->prefix('centre')->name('centre.')->group(function () {
    Route::get('/', [CentreDashboardController::class, 'index'])->name('dashboard');
    Route::post('/licence-fees/{fee}/pay', [CentreDashboardController::class, 'pay'])->name('fees.pay');
});

// FR-002 + cohorts: HQ sees all centres, licensees only their own
Route::middleware(['auth', 'role:admin,licensee'])->prefix('manage')->name('manage.')->group(function () {
    Route::get('/teachers', [TeacherController::class, 'index'])->name('teachers.index');
    Route::post('/teachers', [TeacherController::class, 'store'])->name('teachers.store');
    Route::put('/teachers/{teacher}', [TeacherController::class, 'update'])->name('teachers.update');
    Route::post('/teachers/{teacher}/toggle', [TeacherController::class, 'toggle'])->name('teachers.toggle');
    Route::post('/teachers/{teacher}/password', [TeacherController::class, 'resetPassword'])->name('teachers.password');
    Route::put('/teachers/{teacher}/assignments', [TeacherController::class, 'assign'])->name('teachers.assign');
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::put('/students/{child}/cohort', [StudentController::class, 'assign'])->name('students.assign');
    Route::get('/cohorts', [CohortController::class, 'index'])->name('cohorts.index');
    Route::post('/cohorts', [CohortController::class, 'store'])->name('cohorts.store');
    Route::put('/cohorts/{cohort}', [CohortController::class, 'update'])->name('cohorts.update');
    Route::delete('/cohorts/{cohort}', [CohortController::class, 'destroy'])->name('cohorts.destroy');
});

// URS FR-011 / FR-012: module builder. HQ and content managers edit drafts; only HQ publishes.
Route::middleware(['auth', 'role:admin,content'])->prefix('admin/modules')->name('admin.modules')->group(function () {
    Route::get('/', [ModuleBuilderController::class, 'index']);
    Route::post('/', [ModuleBuilderController::class, 'store'])->name('.store');
    Route::get('/{module}', [ModuleBuilderController::class, 'edit'])->name('.edit');
    Route::post('/{module}/drafts', [ModuleBuilderController::class, 'startDraft'])->name('.draft');
    Route::put('/{module}/versions/{version}', [ModuleBuilderController::class, 'save'])->name('.save');
    Route::post('/{module}/versions/{version}/submit', [ModuleBuilderController::class, 'submit'])->name('.submit');
    Route::delete('/{module}/versions/{version}', [ModuleBuilderController::class, 'discard'])->name('.discard');
    Route::post('/{module}/uploads', [ModuleBuilderController::class, 'upload'])->middleware('throttle:60,1')->name('.upload');
});
Route::middleware(['auth', 'role:admin'])->prefix('admin/modules')->name('admin.modules')->group(function () {
    Route::post('/{module}/versions/{version}/publish', [ModuleBuilderController::class, 'publish'])->name('.publish');
    Route::post('/{module}/versions/{version}/return', [ModuleBuilderController::class, 'returnToDraft'])->name('.return');
    Route::put('/{module}/placement', [ModuleBuilderController::class, 'placement'])->name('.placement');
    Route::put('/{module}/archive', [ModuleBuilderController::class, 'archive'])->name('.archive');
    Route::post('/content-team', [ModuleBuilderController::class, 'addContentManager'])->name('.team');
});

// URS FR-019 / FR-021: live classes. HQ schedules; the trainer (and HQ) runs the register.
Route::middleware(['auth', 'role:admin'])->prefix('live-classes')->name('live-classes.')->group(function () {
    Route::get('/', [LiveSessionController::class, 'index'])->name('index');
    Route::post('/', [LiveSessionController::class, 'store'])->name('store');
    Route::put('/{session}', [LiveSessionController::class, 'update'])->name('update');
    Route::post('/{session}/cancel', [LiveSessionController::class, 'cancel'])->name('cancel');
    Route::post('/trainers', [LiveSessionController::class, 'addTrainer'])->name('trainers');
});
Route::middleware(['auth', 'role:admin,trainer,teacher'])->prefix('live-classes')->name('live-classes.')->group(function () {
    Route::get('/{session}', [LiveSessionController::class, 'show'])->name('show');
    Route::post('/{session}/attendance', [LiveSessionController::class, 'mark'])->name('mark');
    Route::post('/{session}/close', [LiveSessionController::class, 'close'])->name('close');
});
Route::middleware(['auth'])->get('/live-classes/{session}/calendar.ics', [LiveSessionController::class, 'ics'])->name('live-classes.ics');

// URS FR-016: teacher review of home actions, and the private evidence photo.
Route::middleware(['auth', 'role:admin,teacher,trainer'])->prefix('home-actions')->name('home-actions.')->group(function () {
    Route::post('/{assignment}/approve', [HomeActionController::class, 'approve'])->name('approve');
    Route::post('/{assignment}/send-back', [HomeActionController::class, 'teacherReturn'])->name('send-back');
});
Route::middleware(['auth'])->get('/home-actions/{assignment}/evidence', [HomeActionController::class, 'evidence'])->name('home-actions.evidence');

// URS FR-009: a cohort's learning journey. HQ, the centre's licensee and the cohort's teachers can see it; only HQ overrides it.
Route::middleware(['auth', 'role:admin,licensee,teacher,trainer'])->group(function () {
    Route::get('/cohorts/{cohort}/journey', [JourneyController::class, 'show'])->name('cohorts.journey');
});
Route::middleware(['auth', 'role:admin'])->prefix('cohorts/{cohort}/journey')->name('cohorts.journey.')->group(function () {
    Route::put('/modules/{module}', [JourneyController::class, 'override'])->name('override');
    Route::delete('/modules/{module}', [JourneyController::class, 'reset'])->name('reset');
    Route::put('/open-all', [JourneyController::class, 'openAll'])->name('open-all');
});

// Teachers (and later trainers)
Route::middleware(['auth', 'role:teacher,trainer'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/', [TeacherDashboardController::class, 'index'])->name('dashboard');
});
