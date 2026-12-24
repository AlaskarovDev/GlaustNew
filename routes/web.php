<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AjaxController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\CompanySwitchController;
use App\Http\Controllers\Auth;
use App\Http\Controllers\BankAccountController;
use App\Http\Controllers\BankAuditController;
use App\Http\Controllers\BankTransactionController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\CounterpartyController;
use App\Http\Controllers\CurrencyExchangeController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DealPaymentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FounderController;
use App\Http\Controllers\InvoiceApprovalController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LogisticsActController;
use App\Http\Controllers\ObligationController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MyWorkController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SalesDocumentController;
use App\Http\Controllers\Settings;
use App\Http\Controllers\Warehouse;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

/* ---------- guests ---------- */
Route::middleware('guest')->group(function () {
    Route::get('/login', [Auth\LoginController::class, 'show'])->name('login');
    Route::post('/login', [Auth\LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/two-factor-challenge', [Auth\LoginController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [Auth\LoginController::class, 'verifyChallenge'])->middleware('throttle:login')->name('two-factor.verify');

    Route::get('/register', [Auth\RegisterController::class, 'show'])->name('register');
    Route::post('/register', [Auth\RegisterController::class, 'store'])->middleware('throttle:login');

    Route::get('/forgot-password', [Auth\PasswordController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [Auth\PasswordController::class, 'email'])->middleware('throttle:login')->name('password.email');
    Route::get('/reset-password/{token}', [Auth\PasswordController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [Auth\PasswordController::class, 'update'])->middleware('throttle:login')->name('password.update');

    Route::get('/invitation/{token}', [Auth\InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitation/{token}', [Auth\InvitationController::class, 'store'])->middleware('throttle:login')->name('invitation.accept');
});

Route::post('/logout', [Auth\LoginController::class, 'destroy'])->middleware('auth')->name('logout');
/* back from «Bu istifadəçi kimi daxil ol» — outside the tenant group: the user's company may be closed */
Route::post('/impersonation/stop', [Settings\ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');

/* Layihə idarəetməsi: a user's calendar feed for Google Calendar / Outlook / iPhone — by its secret link, no session */
Route::get('/calendar/{token}.ics', \App\Http\Controllers\Workflow\CalendarFeedController::class)->where('token', '[A-Za-z0-9]{40,64}')
    ->middleware('throttle:60,1')->name('workflow.feed');

/* ---------- platform owner ---------- */
/* Interface language — for guests (login page) and signed-in users alike */
Route::post('/locale', function (\Illuminate\Http\Request $request) {
    $locale = $request->validate(['locale' => ['required', \Illuminate\Validation\Rule::in(array_keys(config('glaust.locales')))]])['locale'];
    $request->session()->put('locale', $locale);
    $request->user()?->forceFill(['locale' => $locale])->save();

    return back();
})->middleware('throttle:30,1')->name('locale');

Route::middleware(['auth', 'superadmin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [Admin\AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/companies', [Admin\AdminController::class, 'companies'])->name('companies.index');
    Route::get('/companies/create', [Admin\AdminController::class, 'createCompany'])->name('companies.create');
    Route::post('/companies', [Admin\AdminController::class, 'storeCompany'])->name('companies.store');
    Route::get('/companies/{company}', [Admin\AdminController::class, 'company'])->name('companies.show');
    Route::post('/companies/{company}/users', [Admin\AdminController::class, 'storeUser'])->name('companies.users.store');
    Route::put('/companies/{company}/users/{user}', [Admin\AdminController::class, 'updateUser'])->name('companies.users.update');
    Route::put('/companies/{company}', [Admin\AdminController::class, 'updateCompany'])->name('companies.update');
    Route::get('/plans', [Admin\AdminController::class, 'plans'])->name('plans.index');
    Route::post('/plans', [Admin\AdminController::class, 'storePlan'])->name('plans.store');
    Route::put('/plans/{plan}', [Admin\AdminController::class, 'updatePlan'])->name('plans.update');
    Route::get('/logs', [Admin\AdminController::class, 'logs'])->name('logs');
});

/* ---------- tenant application ---------- */
Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('/subscription/expired', [Settings\SubscriptionController::class, 'expired'])->name('subscription.expired');
    Route::post('/companies/{company}/switch', [CompanySwitchController::class, 'switch'])->name('company.switch');
    Route::post('/companies', [CompanySwitchController::class, 'store'])->middleware('throttle:10,1')->name('company.store');

    Route::get('/', [DashboardController::class, 'index'])->middleware('can:dashboard.view')->name('dashboard');
    Route::post('/dashboard/layout', [DashboardController::class, 'saveLayout'])->name('dashboard.layout');

    Route::get('/my-work', [MyWorkController::class, 'index'])->name('my-work');
    Route::post('/reminders', [MyWorkController::class, 'storeReminder'])->name('reminders.store');
    Route::post('/reminders/{reminder}/done', [MyWorkController::class, 'doneReminder'])->name('reminders.done');
    Route::delete('/reminders/{reminder}', [MyWorkController::class, 'destroyReminder'])->name('reminders.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('/profile/theme', [ProfileController::class, 'theme'])->name('profile.theme');
    Route::post('/profile/two-factor', [ProfileController::class, 'enableTwoFactor'])->name('profile.2fa.enable');
    Route::post('/profile/two-factor/confirm', [ProfileController::class, 'confirmTwoFactor'])->name('profile.2fa.confirm');
    Route::delete('/profile/two-factor', [ProfileController::class, 'disableTwoFactor'])->name('profile.2fa.disable');
    Route::post('/profile/sessions/logout-others', [ProfileController::class, 'logoutOthers'])->name('profile.sessions.others');

    Route::prefix('ajax')->name('ajax.')->middleware('throttle:ajax')->group(function () {
        Route::post('/payment-terms/translate', [AjaxController::class, 'translateTerms'])->name('terms.translate');
        Route::post('/line-notes', [AjaxController::class, 'lineNotes'])->name('line-notes');
        Route::get('/ticker', [AjaxController::class, 'ticker'])->name('ticker');
        Route::get('/my-day', [AjaxController::class, 'myDay'])->name('my-day');
        Route::get('/search', [AjaxController::class, 'search'])->name('search');
        Route::get('/rate', [AjaxController::class, 'rate'])->name('rate');
        Route::get('/cross-rate', [AjaxController::class, 'cross'])->name('cross-rate');
        Route::get('/deals/{deal}/fx', [AjaxController::class, 'dealFx'])->name('deal-fx');
        Route::get('/lookup/{type}', [AjaxController::class, 'lookup'])->whereIn('type', ['counterparties', 'contracts', 'projects', 'deals', 'users'])->name('lookup');
        Route::post('/counterparties', [AjaxController::class, 'storeCounterparty'])->name('counterparties.store');
        Route::post('/tasks/{task}/complete', [AjaxController::class, 'completeTask'])->name('tasks.complete');
        Route::post('/reminders/{reminder}/read', [AjaxController::class, 'readReminder'])->name('reminders.read');
        Route::post('/reminders/{reminder}/snooze', [AjaxController::class, 'snoozeReminder'])->name('reminders.snooze');
    });

    Route::get('/currency', [CurrencyController::class, 'index'])->middleware('can:currency.view')->name('currency.index');
    Route::get('/exchanges', [\App\Http\Controllers\ExchangeRateController::class, 'index'])->middleware('can:currency.view')->name('exchanges.index');
    Route::post('/exchanges/investing', [\App\Http\Controllers\ExchangeRateController::class, 'investing'])->middleware('can:currency.view')->name('exchanges.investing');
    Route::middleware('can:currency.import')->prefix('currency/import')->name('currency.import.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CurrencyImportController::class, 'index'])->name('index');
        Route::get('/template', [\App\Http\Controllers\CurrencyImportController::class, 'template'])->name('template');
        Route::post('/xml', [\App\Http\Controllers\CurrencyImportController::class, 'xml'])->name('xml');
        Route::post('/excel', [\App\Http\Controllers\CurrencyImportController::class, 'excel'])->name('excel');
        Route::post('/', [\App\Http\Controllers\CurrencyImportController::class, 'store'])->name('store');
        Route::delete('/{rate}', [\App\Http\Controllers\CurrencyImportController::class, 'destroy'])->name('destroy');
    });
    Route::get('/fx-difference', [\App\Http\Controllers\FxDifferenceController::class, 'index'])->middleware('can:currency.view')->name('fx-difference.index');

    /* The AI assistant at the corner of every page */
    Route::prefix('assistant')->name('assistant.')->group(function () {
        Route::get('/conversations', [\App\Http\Controllers\AssistantController::class, 'conversations'])->name('conversations');
        Route::get('/conversations/{conversation}', [\App\Http\Controllers\AssistantController::class, 'show'])->name('show');
        Route::delete('/conversations/{conversation}', [\App\Http\Controllers\AssistantController::class, 'destroy'])->name('destroy');
        Route::delete('/conversations', [\App\Http\Controllers\AssistantController::class, 'destroyAll'])->name('destroy-all');
        Route::post('/send', [\App\Http\Controllers\AssistantController::class, 'send'])->middleware('throttle:20,1')->name('send');
    });

    /* Poçt qutusu: the user's own mail, read by Claude, with pop-ups of new letters */
    Route::prefix('mail')->name('mail.')->controller(\App\Http\Controllers\MailboxController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/account', 'account')->name('account');
        Route::post('/account', 'connect')->middleware('throttle:10,1')->name('connect');
        Route::delete('/account', 'disconnect')->name('disconnect');
        Route::post('/sync', 'sync')->middleware('throttle:6,1')->name('sync');
        Route::get('/popups', 'popups')->name('popups');
        Route::post('/dismiss', 'dismissAll')->name('dismiss-all');
        Route::get('/{message}', 'show')->name('show');
        Route::get('/{message}/attachments/{index}', 'attachment')->whereNumber('index')->name('attachment');
        Route::put('/{message}/deal', 'deal')->name('deal');
        Route::post('/{message}/analyze', 'analyze')->middleware('throttle:10,1')->name('analyze');
        Route::post('/{message}/dismiss', 'dismiss')->name('dismiss');
    });

    /* Layihə idarəetməsi — the Trades' board (separate from the projects & tasks below) */
    Route::middleware('can:projects.view')->prefix('workflow')->name('workflow.')->group(function () {
        $W = \App\Http\Controllers\Workflow\WorkflowController::class;
        Route::get('/', [$W, 'index'])->name('index');
        Route::post('/sync', [$W, 'sync'])->middleware('throttle:20,1')->name('sync');
        Route::post('/calendar-token', [$W, 'calendarToken'])->name('calendar-token');
        Route::post('/board-company', [$W, 'boardCompany'])->name('board-company');
        Route::get('/settings', [\App\Http\Controllers\Workflow\WorkflowStageController::class, 'edit'])->middleware('can:settings.update')->name('settings');
        Route::put('/settings', [\App\Http\Controllers\Workflow\WorkflowStageController::class, 'update'])->middleware('can:settings.update')->name('settings.update');
        Route::prefix('/card/{company}/{deal}')->whereNumber(['company', 'deal'])->group(function () use ($W) {
            Route::get('/', [$W, 'show'])->name('card');
            Route::post('/move', [$W, 'move'])->name('move');
            Route::post('/stage', [$W, 'moveForm'])->name('stage');
            Route::post('/handoff', [$W, 'handoff'])->name('handoff');
            Route::post('/next', [$W, 'next'])->name('next');
            Route::put('/meta', [$W, 'meta'])->name('meta');
            Route::post('/comments', [$W, 'comment'])->name('comment');
            Route::post('/items', [$W, 'storeItem'])->name('items.store');
            Route::post('/items/{item}', [$W, 'toggleItem'])->whereNumber('item')->name('items.toggle');
            Route::delete('/items/{item}', [$W, 'destroyItem'])->whereNumber('item')->name('items.destroy');
        });
    });

    /* Projects & tasks */
    Route::middleware('can:projects.view')->group(function () {
        Route::get('/obligations', [ObligationController::class, 'index'])->name('obligations.index');
        Route::get('/projects/export', [ProjectController::class, 'export'])->middleware('can:projects.export')->name('projects.export');
        Route::resource('projects', ProjectController::class);
        Route::post('/projects/{project}/milestones', [ProjectController::class, 'storeMilestone'])->name('projects.milestones.store');
        Route::put('/projects/{project}/milestones/{milestone}', [ProjectController::class, 'updateMilestone'])->name('projects.milestones.update');
        Route::delete('/projects/{project}/milestones/{milestone}', [ProjectController::class, 'destroyMilestone'])->name('projects.milestones.destroy');

        // Trade-lər (deals) and their invoices
        Route::get('/projects/{project}/deals/create', [DealController::class, 'create'])->name('deals.create');
        Route::post('/projects/{project}/deals', [DealController::class, 'store'])->name('deals.store');
        Route::get('/deals/{deal}', [DealController::class, 'show'])->name('deals.show');
        Route::get('/deals/{deal}/edit', [DealController::class, 'edit'])->name('deals.edit');
        Route::put('/deals/{deal}', [DealController::class, 'update'])->name('deals.update');
        Route::post('/deals/{deal}/contract-files/{attachment}/read', [DealController::class, 'readContract'])->name('deals.contract-files.read');
        Route::delete('/deals/{deal}', [DealController::class, 'destroy'])->name('deals.destroy');
        Route::post('/deals/{deal}/payments', [DealPaymentController::class, 'store'])->name('deals.payments.store');
        Route::delete('/deals/{deal}/payments/{payment}', [DealPaymentController::class, 'destroy'])->name('deals.payments.destroy');
        Route::put('/deals/{deal}/supplier-payments/{supplierPayment}', [DealPaymentController::class, 'updateSupplierPayment'])->name('deals.supplier-payments.update');
        Route::delete('/deals/{deal}/supplier-payments/{supplierPayment}', [DealPaymentController::class, 'destroySupplierPayment'])->name('deals.supplier-payments.destroy');
        Route::post('/deals/{deal}/logistics-acts', [LogisticsActController::class, 'store'])->name('deals.logistics-acts.store');
        Route::post('/deals/{deal}/logistics-acts/{act}/pay', [LogisticsActController::class, 'pay'])->name('deals.logistics-acts.pay');
        Route::patch('/deals/{deal}/logistics-acts/{act}/act', [LogisticsActController::class, 'attachAct'])->name('deals.logistics-acts.act');
        Route::post('/deals/{deal}/logistics-acts/{act}/remind', [LogisticsActController::class, 'remind'])->name('deals.logistics-acts.remind');
        Route::put('/deals/{deal}/logistics-acts/{act}', [LogisticsActController::class, 'update'])->name('deals.logistics-acts.update');
        Route::put('/deals/{deal}/logistics-payments/{payment}', [LogisticsActController::class, 'updatePayment'])->name('deals.logistics-payments.update');
        Route::delete('/deals/{deal}/logistics-acts/{act}', [LogisticsActController::class, 'destroy'])->name('deals.logistics-acts.destroy');
        Route::delete('/deals/{deal}/logistics-payments/{payment}', [LogisticsActController::class, 'destroyPayment'])->name('deals.logistics-payments.destroy');
        Route::get('/invoices/template', [InvoiceController::class, 'template'])->name('invoices.template');
        Route::post('/deals/{deal}/invoices/import', [InvoiceController::class, 'import'])->name('invoices.import');
        Route::get('/deals/{deal}/invoices/import/{token}', [InvoiceController::class, 'importReview'])->name('invoices.import.review');
        Route::post('/deals/{deal}/invoices/import/{token}', [InvoiceController::class, 'importConfirm'])->name('invoices.import.confirm');
        Route::post('/deals/{deal}/invoices/import/{token}/retry', [InvoiceController::class, 'importRetry'])->name('invoices.import.retry');
        Route::post('/deals/{deal}/invoices/manual', [InvoiceController::class, 'manual'])->name('invoices.manual');
        Route::post('/invoices/{invoice}/final', [InvoiceController::class, 'final'])->name('invoices.final');
        Route::delete('/invoices/{invoice}/final', [InvoiceController::class, 'clearFinal'])->name('invoices.final.clear');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/export', [InvoiceController::class, 'export'])->name('invoices.export');
        Route::put('/invoices/{invoice}/status', [InvoiceController::class, 'status'])->name('invoices.status');
        Route::put('/invoices/{invoice}/payment-plan', [InvoiceController::class, 'paymentPlan'])->name('invoices.payment-plan');
        Route::post('/invoices/{invoice}/terms', [InvoiceController::class, 'terms'])->name('invoices.terms');
        Route::put('/invoices/{invoice}/items', [InvoiceController::class, 'updateItems'])->name('invoices.items.update');
        Route::patch('/invoices/{invoice}/items/order', [InvoiceController::class, 'orderItems'])->name('invoices.items.order');
        Route::patch('/invoices/{invoice}/items/overrides', [InvoiceController::class, 'overrideItems'])->name('invoices.items.overrides');
        Route::patch('/invoices/{invoice}/items/rounding', [InvoiceController::class, 'roundColumn'])->name('invoices.items.rounding');
        Route::post('/invoices/{invoice}/logistics', [InvoiceController::class, 'logistics'])->name('invoices.logistics');
        Route::delete('/invoices/{invoice}/logistics', [InvoiceController::class, 'clearLogistics'])->name('invoices.logistics.clear');
        Route::post('/invoices/{invoice}/commission', [InvoiceController::class, 'commission'])->name('invoices.commission');
        Route::delete('/invoices/{invoice}/commission', [InvoiceController::class, 'clearCommission'])->name('invoices.commission.clear');
        Route::post('/invoices/{invoice}/rub', [InvoiceController::class, 'rub'])->name('invoices.rub');
        Route::patch('/invoices/{invoice}/rub/rate', [InvoiceController::class, 'rubRate'])->name('invoices.rub.rate');
        Route::delete('/invoices/{invoice}/rub', [InvoiceController::class, 'clearRub'])->name('invoices.rub.clear');
        Route::post('/invoices/{invoice}/needs-proforma', [InvoiceController::class, 'needsProforma'])->name('invoices.needs-proforma');
        Route::post('/invoices/{invoice}/documents', [InvoiceController::class, 'documents'])->name('invoices.documents');
        Route::post('/invoices/{invoice}/approval', [InvoiceApprovalController::class, 'submit'])->name('invoices.approval.submit');
        Route::post('/invoices/{invoice}/approval/decide', [InvoiceApprovalController::class, 'decide'])->name('invoices.approval.decide');
        Route::post('/invoices/{invoice}/adjustments', [\App\Http\Controllers\InvoiceAdjustmentController::class, 'store'])->name('invoices.adjustments.store');
        Route::patch('/invoice-adjustments/{adjustment}', [\App\Http\Controllers\InvoiceAdjustmentController::class, 'update'])->name('invoice-adjustments.update');
        Route::delete('/invoice-adjustments/{adjustment}', [\App\Http\Controllers\InvoiceAdjustmentController::class, 'destroy'])->name('invoice-adjustments.destroy');
        Route::post('/invoices/{invoice}/approval/withdraw', [InvoiceApprovalController::class, 'withdraw'])->name('invoices.approval.withdraw');
        Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

        // Buyer's documents (proforma, specification): generated, then editable, PDF from the current state
        Route::get('/sales-documents/{document}', [SalesDocumentController::class, 'show'])->name('sales-documents.show');
        Route::put('/sales-documents/{document}', [SalesDocumentController::class, 'update'])->name('sales-documents.update');
        Route::post('/sales-documents/{document}/refresh', [SalesDocumentController::class, 'refresh'])->name('sales-documents.refresh');
        Route::get('/sales-documents/{document}/pdf', [SalesDocumentController::class, 'pdf'])->name('sales-documents.pdf');
        Route::post('/sales-documents/{document}/email', [SalesDocumentController::class, 'email'])->middleware('throttle:10,1')->name('sales-documents.email');
        Route::get('/sales-documents/{document}/xlsx', [SalesDocumentController::class, 'xlsx'])->name('sales-documents.xlsx');
        Route::post('/sales-documents/{document}/to-proforma', [SalesDocumentController::class, 'toProforma'])->name('sales-documents.to-proforma');
        Route::delete('/sales-documents/{document}', [SalesDocumentController::class, 'destroy'])->name('sales-documents.destroy');
        Route::post('/sales-documents/{document}/packing-ai', [\App\Http\Controllers\PackingAiController::class, 'start'])->middleware('throttle:10,1')->name('packing-ai.start');
        Route::post('/sales-documents/{document}/packing-ai/undo', [\App\Http\Controllers\PackingAiController::class, 'undo'])->name('packing-ai.undo');
        Route::post('/sales-documents/{document}/packing-ai/clear', [\App\Http\Controllers\PackingAiController::class, 'clear'])->name('packing-ai.clear');
        Route::get('/packing-ai/{run}', [\App\Http\Controllers\PackingAiController::class, 'status'])->name('packing-ai.status');

        Route::get('/tasks/export', [TaskController::class, 'export'])->middleware('can:projects.export')->name('tasks.export');
        Route::resource('tasks', TaskController::class);
        Route::post('/tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
        Route::post('/tasks/{task}/checklist', [TaskController::class, 'addChecklist'])->name('tasks.checklist.store');
        Route::post('/tasks/{task}/checklist/{item}', [TaskController::class, 'toggleChecklist'])->name('tasks.checklist.toggle');
        Route::delete('/tasks/{task}/checklist/{item}', [TaskController::class, 'destroyChecklist'])->name('tasks.checklist.destroy');
        Route::post('/tasks/{task}/comments', [TaskController::class, 'comment'])->name('tasks.comments.store');
        Route::post('/tasks/{task}/time', [TaskController::class, 'logTime'])->name('tasks.time.store');
    });

    /* CRM */
    Route::middleware('can:crm.view')->group(function () {
        Route::get('/counterparties/export', [CounterpartyController::class, 'export'])->middleware('can:crm.export')->name('counterparties.export');
        Route::get('/counterparties/{counterparty}/ledger', [CounterpartyController::class, 'ledger'])->name('counterparties.ledger');
        Route::resource('counterparties', CounterpartyController::class);
    });

    /* Contracts */
    Route::middleware('can:contracts.view')->group(function () {
        Route::get('/contracts/export', [ContractController::class, 'export'])->middleware('can:contracts.export')->name('contracts.export');
        // a contract read from its file by AI (before /contracts/{contract})
        Route::post('/contracts/import', [\App\Http\Controllers\ContractImportController::class, 'store'])->middleware(['can:contracts.create', 'throttle:20,1'])->name('contracts.import');
        Route::get('/contracts/import/{token}', [\App\Http\Controllers\ContractImportController::class, 'review'])->middleware('can:contracts.create')->name('contracts.import.review');
        Route::resource('contracts', ContractController::class);
        Route::get('/contracts/{contract}/pdf', [ContractController::class, 'pdf'])->name('contracts.pdf');
        Route::post('/contracts/{contract}/payments/{payment}/toggle', [ContractController::class, 'togglePayment'])->middleware('can:contracts.update')->name('contracts.payments.toggle');
    });

    /* Bank */
    Route::middleware('can:expenses.view')->group(function () {
        Route::get('/expenses/categories', [ExpenseController::class, 'categories'])->name('expenses.categories');
        Route::post('/expenses/categories', [ExpenseController::class, 'storeCategory'])->name('expenses.categories.store');
        Route::put('/expenses/categories/{category}', [ExpenseController::class, 'updateCategory'])->name('expenses.categories.update');
        Route::delete('/expenses/categories/{category}', [ExpenseController::class, 'destroyCategory'])->name('expenses.categories.destroy');
        Route::resource('expenses', ExpenseController::class)->except(['show']);
    });
    Route::middleware('can:bank.view')->group(function () {
        Route::resource('founders', FounderController::class)->except(['show', 'create']);
        Route::resource('company-loans', \App\Http\Controllers\CompanyLoanController::class)->except(['show', 'create'])->parameters(['company-loans' => 'loan'])->whereNumber('loan');
    });

    /* Üzləşmə aktları */
    Route::middleware('can:crm.view')->group(function () {
        Route::get('/reconciliation', [\App\Http\Controllers\ReconciliationController::class, 'index'])->name('reconciliation.index');
        Route::get('/reconciliation/{counterparty}', [\App\Http\Controllers\ReconciliationController::class, 'show'])->name('reconciliation.show');
    });

    /* Satınalma */
    Route::middleware('can:purchasing.view')->prefix('purchasing')->name('purchasing.')->group(function () {
        $c = \App\Http\Controllers\Purchasing\PurchasingController::class;
        Route::get('/orders', [$c, 'orders'])->name('orders.index');
        Route::get('/orders/create', [$c, 'createOrder'])->name('orders.create');
        Route::post('/orders', [$c, 'storeOrder'])->name('orders.store');
        Route::get('/orders/{order}', [$c, 'showOrder'])->name('orders.show');
        Route::post('/orders/{order}/close', [$c, 'closeOrder'])->name('orders.close');
        Route::get('/receipts', [$c, 'receipts'])->name('receipts.index');
        Route::get('/receipts/create', [$c, 'createReceipt'])->name('receipts.create');
        Route::post('/receipts', [$c, 'storeReceipt'])->name('receipts.store');
        Route::get('/receipts/{receipt}', [$c, 'showReceipt'])->name('receipts.show');
        Route::post('/receipts/{receipt}/cancel', [$c, 'cancelReceipt'])->name('receipts.cancel');
        Route::get('/allocations', [$c, 'allocations'])->name('allocations.index');
        Route::get('/allocations/create', [$c, 'createAllocation'])->name('allocations.create');
        Route::post('/allocations', [$c, 'storeAllocation'])->name('allocations.store');
        Route::get('/allocations/{allocation}', [$c, 'showAllocation'])->name('allocations.show');
        Route::post('/allocations/{allocation}/cancel', [$c, 'cancelAllocation'])->name('allocations.cancel');
    });

    /* Anbar */
    Route::middleware('can:warehouse.view')->prefix('warehouse')->name('warehouse.')->group(function () {
        Route::get('/', [Warehouse\StockController::class, 'index'])->name('stock');
        Route::resource('products', Warehouse\ProductController::class);
        Route::get('/warehouses', [Warehouse\WarehouseController::class, 'index'])->name('warehouses.index');
        Route::post('/warehouses', [Warehouse\WarehouseController::class, 'store'])->name('warehouses.store');
        Route::get('/warehouses/{warehouse}/edit', [Warehouse\WarehouseController::class, 'edit'])->name('warehouses.edit');
        Route::put('/warehouses/{warehouse}', [Warehouse\WarehouseController::class, 'update'])->name('warehouses.update');
        Route::delete('/warehouses/{warehouse}', [Warehouse\WarehouseController::class, 'destroy'])->name('warehouses.destroy');
        Route::get('/documents', [Warehouse\StockDocumentController::class, 'index'])->name('documents.index');
        Route::get('/documents/create', [Warehouse\StockDocumentController::class, 'create'])->name('documents.create');
        Route::post('/documents', [Warehouse\StockDocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}', [Warehouse\StockDocumentController::class, 'show'])->name('documents.show');
        Route::post('/documents/{document}/cancel', [Warehouse\StockDocumentController::class, 'cancel'])->name('documents.cancel');
    });

    Route::middleware('can:bank.view')->prefix('bank')->name('bank.')->group(function () {
        Route::get('/transactions/export', [BankTransactionController::class, 'export'])->middleware('can:bank.export')->name('transactions.export');
        Route::resource('transactions', BankTransactionController::class);
        Route::get('/accounts/{account}/statement', [BankAccountController::class, 'statement'])->name('accounts.statement');
        Route::get('/exchanges', [CurrencyExchangeController::class, 'index'])->name('exchanges.index');
        Route::post('/exchanges', [CurrencyExchangeController::class, 'store'])->name('exchanges.store');
        Route::delete('/exchanges/orphans', [CurrencyExchangeController::class, 'purgeOrphans'])->name('exchanges.orphans');
        Route::get('/exchanges/{exchange}/edit', [CurrencyExchangeController::class, 'edit'])->name('exchanges.edit');
        Route::put('/exchanges/{exchange}', [CurrencyExchangeController::class, 'update'])->name('exchanges.update');
        Route::delete('/exchanges/{exchange}', [CurrencyExchangeController::class, 'destroy'])->name('exchanges.destroy');
        Route::resource('accounts', BankAccountController::class)->except(['show']);
        Route::get('/audits', [BankAuditController::class, 'index'])->name('audits.index');
        Route::post('/audits', [BankAuditController::class, 'store'])->name('audits.store');
        Route::get('/audits/{audit}', [BankAuditController::class, 'show'])->name('audits.show');
        Route::post('/audits/{audit}/fix', [BankAuditController::class, 'fix'])->name('audits.fix');
        Route::post('/audits/{audit}/link', [BankAuditController::class, 'link'])->name('audits.link');
        Route::delete('/audits/{audit}/link/{group}', [BankAuditController::class, 'unlink'])->whereUuid('group')->name('audits.unlink');
        Route::delete('/audits/{audit}', [BankAuditController::class, 'destroy'])->name('audits.destroy');
    });

    /* Logistics */
    Route::middleware('can:logistics.view')->group(function () {
        Route::get('/shipments/export', [ShipmentController::class, 'export'])->middleware('can:logistics.export')->name('shipments.export');
        Route::resource('shipments', ShipmentController::class);
        Route::post('/shipments/{shipment}/status', [ShipmentController::class, 'status'])->middleware('can:logistics.update')->name('shipments.status');
        Route::post('/shipments/{shipment}/costs', [ShipmentController::class, 'storeCost'])->middleware('can:logistics.update')->name('shipments.costs.store');
        Route::delete('/shipments/{shipment}/costs/{cost}', [ShipmentController::class, 'destroyCost'])->middleware('can:logistics.update')->name('shipments.costs.destroy');
    });

    /* Reports */
    Route::middleware('can:reports.view')->group(function () {
        Route::get('/team', [\App\Http\Controllers\TeamController::class, 'index'])->name('team.index');
        Route::get('/analytics/{report}', [AnalyticsController::class, 'show'])->whereIn('report', array_keys(config('glaust.analytics')))->name('analytics.show');
        Route::get('/profit', [\App\Http\Controllers\ProfitController::class, 'index'])->name('profit.index');
        Route::get('/profit/projects/{project}', [\App\Http\Controllers\ProfitController::class, 'project'])->name('profit.project');
        Route::get('/profit/projects/{project}/export', [\App\Http\Controllers\ProfitController::class, 'export'])->middleware('can:reports.export')->name('profit.export');
        Route::get('/profit/deals/{deal}', [\App\Http\Controllers\ProfitController::class, 'deal'])->name('profit.deal');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/export', [ReportController::class, 'export'])->middleware('can:reports.export')->name('reports.export');
    });

    /* Files */
    Route::post('/attachments', [AttachmentController::class, 'store'])->name('attachments.store');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'download'])->name('attachments.download');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

    /* Excel import */
    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('/imports/template/{type}', [ImportController::class, 'template'])->name('imports.template');
    Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
    // ATF workbook → Trades worked through end to end (before /imports/{import})
    Route::get('/imports/atf', [\App\Http\Controllers\AtfImportController::class, 'create'])->name('imports.atf.create');
    Route::get('/imports/atf/template', [\App\Http\Controllers\AtfImportController::class, 'template'])->name('imports.atf.template');
    Route::post('/imports/atf', [\App\Http\Controllers\AtfImportController::class, 'store'])->name('imports.atf.store');
    Route::get('/imports/atf/{token}', [\App\Http\Controllers\AtfImportController::class, 'show'])->where('token', '[A-Za-z0-9]{24}')->name('imports.atf.show');
    Route::post('/imports/atf/{token}/rows/{n}', [\App\Http\Controllers\AtfImportController::class, 'row'])->where(['token' => '[A-Za-z0-9]{24}', 'n' => '[0-9]+'])->middleware('throttle:600,1')->name('imports.atf.row');
    Route::get('/imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('/imports/{import}/run', [ImportController::class, 'run'])->name('imports.run');
    Route::get('/imports/{import}/errors', [ImportController::class, 'errors'])->name('imports.errors');

    /* Settings */
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [Settings\SettingsController::class, 'index'])->name('index');
        Route::middleware('can:settings.view')->group(function () {
            Route::get('/company', [Settings\SettingsController::class, 'company'])->name('company');
            Route::put('/company', [Settings\SettingsController::class, 'updateCompany'])->middleware('can:settings.update')->name('company.update');
            Route::get('/general', [Settings\SettingsController::class, 'general'])->name('general');
            Route::put('/general', [Settings\SettingsController::class, 'updateGeneral'])->middleware('can:settings.update')->name('general.update');
            Route::get('/mail', [Settings\SettingsController::class, 'mail'])->name('mail');
            Route::put('/mail', [Settings\SettingsController::class, 'updateMail'])->middleware('can:settings.update')->name('mail.update');
            Route::get('/ai', [Settings\SettingsController::class, 'ai'])->name('ai');
            Route::get('/tickets', [\App\Http\Controllers\AssistantController::class, 'tickets'])->name('tickets');
            Route::put('/ai', [Settings\SettingsController::class, 'updateAi'])->middleware('can:settings.update')->name('ai.update');
            Route::post('/mail/test', [Settings\SettingsController::class, 'testMail'])->middleware('can:settings.update')->name('mail.test');
            Route::get('/approvals', [Settings\SettingsController::class, 'approvals'])->name('approvals');
            Route::put('/approvals', [Settings\SettingsController::class, 'updateApprovals'])->middleware('can:settings.update')->name('approvals.update');
            Route::get('/categories', [Settings\SettingsController::class, 'categories'])->name('categories');
            Route::post('/categories', [Settings\SettingsController::class, 'storeCategory'])->middleware('can:settings.update')->name('categories.store');
            Route::delete('/categories/{category}', [Settings\SettingsController::class, 'destroyCategory'])->middleware('can:settings.update')->name('categories.destroy');
            Route::put('/categories/{category}/cashflow', [Settings\SettingsController::class, 'toggleCashflow'])->middleware('can:settings.update')->name('categories.cashflow');
            Route::get('/bank-fees', [Settings\SettingsController::class, 'bankFees'])->name('bank-fees');
            Route::post('/bank-fees', [Settings\SettingsController::class, 'storeBankFee'])->middleware('can:settings.update')->name('bank-fees.store');
            Route::delete('/bank-fees/{bankFeeRule}', [Settings\SettingsController::class, 'destroyBankFee'])->middleware('can:settings.update')->name('bank-fees.destroy');
        });
        Route::middleware('can:users.view')->group(function () {
            Route::resource('users', Settings\UserController::class)->except(['show']);
            Route::post('/users/{user}/invite', [Settings\UserController::class, 'resendInvite'])->middleware('can:users.update')->name('users.invite');
            Route::post('/users/{user}/logout', [Settings\UserController::class, 'forceLogout'])->middleware('can:users.update')->name('users.logout');
            Route::post('/users/{user}/unlock', [Settings\UserController::class, 'unlock'])->middleware('can:users.update')->name('users.unlock');
            Route::post('/users/{user}/impersonate', [Settings\ImpersonationController::class, 'start'])->middleware('throttle:20,1')->name('users.impersonate');
            Route::resource('roles', Settings\RoleController::class)->except(['show']);
            Route::get('/permissions', [Settings\PermissionController::class, 'index'])->name('permissions.index');
            Route::put('/permissions/roles', [Settings\PermissionController::class, 'updateRoles'])->middleware('can:users.update')->name('permissions.roles');
            Route::get('/permissions/users/{user}', [Settings\PermissionController::class, 'user'])->name('permissions.user');
            Route::put('/permissions/users/{user}', [Settings\PermissionController::class, 'updateUser'])->middleware('can:users.update')->name('permissions.user.update');
        });
        Route::middleware('can:logs.view')->group(function () {
            Route::get('/logs/logins', [Settings\LogController::class, 'logins'])->name('logs.logins');
            Route::get('/logs/sessions', [Settings\LogController::class, 'sessions'])->name('logs.sessions');
            Route::delete('/logs/sessions/{session}', [Settings\LogController::class, 'destroySession'])->middleware('can:users.update')->name('logs.sessions.destroy');
            Route::get('/logs/audit', [Settings\LogController::class, 'audit'])->name('logs.audit');
            Route::get('/logs/mail', [Settings\LogController::class, 'mail'])->name('logs.mail');
        });
    });
});
