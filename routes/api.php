<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\FreelanceController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\LearningController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SavingsController;
use App\Http\Controllers\Api\V1\StatementImportController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\TodayController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WorkController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health/ready', function (): JsonResponse {
        try {
            DB::select('SELECT 1');
            $dbStatus = 'ok';
        } catch (Throwable) {
            return response()->json([
                'error' => [
                    'code' => 'server_error',
                    'message' => 'Database connection is unavailable.',
                ],
            ], 503);
        }

        return response()->json([
            'data' => [
                'status' => 'ready',
                'database' => $dbStatus,
                'server_time' => now()->utc()->toIso8601ZuluString(),
            ],
        ]);
    })->name('api.v1.health.ready');

    Route::get('/meta', function (): JsonResponse {
        return response()->json([
            'data' => [
                'min_supported_app_version' => config('lifeos.min_supported_app_version'),
                'latest_app_version' => config('lifeos.latest_app_version'),
                'server_time' => now()->utc()->toIso8601ZuluString(),
            ],
        ]);
    })->name('api.v1.meta');

    Route::prefix('auth')->group(function (): void {
        Route::middleware('throttle:auth')->group(function (): void {
            Route::post('/register', [AuthController::class, 'register'])->name('api.v1.auth.register');
            Route::post('/login', [AuthController::class, 'login'])->name('api.v1.auth.login');
            Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('api.v1.auth.forgot-password');
            Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('api.v1.auth.reset-password');
        });

        Route::middleware(['auth:sanctum', 'throttle:api', 'user.timezone'])->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::patch('/me', [AuthController::class, 'updateProfile'])->name('api.v1.auth.me.update');
            Route::get('/tokens', [AuthController::class, 'tokens'])->name('api.v1.auth.tokens.index');
            Route::delete('/tokens/{tokenId}', [AuthController::class, 'revokeToken'])
                ->whereNumber('tokenId')
                ->name('api.v1.auth.tokens.destroy');
        });
    });

    Route::middleware(['auth:sanctum', 'throttle:api', 'user.timezone'])->group(function (): void {
        Route::apiResource('accounts', AccountController::class);
        Route::post('accounts/{account}/reconcile', [AccountController::class, 'reconcile'])
            ->name('accounts.reconcile');

        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::get('transactions/lookups', [TransactionController::class, 'lookups'])->name('transactions.lookups');
        Route::post('transactions/import/preview', [StatementImportController::class, 'preview'])->name('transactions.import.preview');
        Route::post('transactions/import/confirm', [StatementImportController::class, 'confirm'])->name('transactions.import.confirm');
        Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::post('transactions', [TransactionController::class, 'store'])
            ->middleware('idempotency')
            ->name('transactions.store');
        Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::patch('transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
        Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');

        Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
        Route::put('budgets/{category}/{month}', [BudgetController::class, 'upsert'])->name('budgets.upsert');
        Route::delete('budgets/{budget}', [BudgetController::class, 'destroy'])->name('budgets.destroy');

        Route::prefix('reports')->group(function (): void {
            Route::get('monthly-summary', [ReportController::class, 'monthlySummary'])->name('reports.monthly-summary');
            Route::get('spending-by-category', [ReportController::class, 'spendingByCategory'])->name('reports.spending-by-category');
            Route::get('cash-flow', [ReportController::class, 'cashFlow'])->name('reports.cash-flow');
            Route::get('net-worth', [ReportController::class, 'netWorth'])->name('reports.net-worth');
        });

        Route::get('loans/payoff-plan', [LoanController::class, 'payoffPlan'])->name('loans.payoff-plan');
        Route::apiResource('loans', LoanController::class);
        Route::get('loans/{loan}/schedule', [LoanController::class, 'schedule'])->name('loans.schedule');
        Route::post('loans/{loan}/payments', [LoanController::class, 'recordPayment'])->name('loans.payments.store');

        Route::apiResource('savings-goals', SavingsController::class)
            ->parameters(['savings-goals' => 'savingsGoal']);
        Route::get('savings-goals/{savingsGoal}/contributions', [SavingsController::class, 'contributions'])->name('savings-goals.contributions.index');
        Route::post('savings-goals/{savingsGoal}/contributions', [SavingsController::class, 'storeContribution'])->name('savings-goals.contributions.store');
        Route::get('savings/streak', [SavingsController::class, 'streak'])->name('savings.streak');

        Route::apiResource('tasks', TaskController::class);
        Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
        Route::get('today', TodayController::class)->name('today');

        Route::get('projects', [WorkController::class, 'projects'])->name('projects.index');
        Route::post('projects', [WorkController::class, 'storeProject'])->name('projects.store');
        Route::patch('projects/{project}', [WorkController::class, 'updateProject'])->name('projects.update');
        Route::delete('projects/{project}', [WorkController::class, 'destroyProject'])->name('projects.destroy');

        Route::get('time-entries', [WorkController::class, 'timeEntries'])->name('time-entries.index');
        Route::post('time-entries', [WorkController::class, 'storeTimeEntry'])
            ->middleware('idempotency')
            ->name('time-entries.store');
        Route::delete('time-entries/{timeEntry}', [WorkController::class, 'destroyTimeEntry'])->name('time-entries.destroy');

        Route::get('time/running', [WorkController::class, 'runningTimer'])->name('time.running');
        Route::post('time/start', [WorkController::class, 'startTimer'])->name('time.start');
        Route::post('time/stop', [WorkController::class, 'stopTimer'])->name('time.stop');
        Route::get('time/summary', [WorkController::class, 'summary'])->name('time.summary');

        Route::get('clients', [FreelanceController::class, 'clients'])->name('clients.index');
        Route::post('clients', [FreelanceController::class, 'storeClient'])->name('clients.store');
        Route::patch('clients/{client}', [FreelanceController::class, 'updateClient'])->name('clients.update');
        Route::delete('clients/{client}', [FreelanceController::class, 'destroyClient'])->name('clients.destroy');

        Route::get('invoices', [FreelanceController::class, 'invoices'])->name('invoices.index');
        Route::post('invoices', [FreelanceController::class, 'storeInvoice'])->name('invoices.store');
        Route::get('invoices/{invoice}', [FreelanceController::class, 'showInvoice'])->name('invoices.show');
        Route::patch('invoices/{invoice}', [FreelanceController::class, 'updateInvoice'])->name('invoices.update');
        Route::post('invoices/{invoice}/mark-paid', [FreelanceController::class, 'markPaid'])->name('invoices.mark-paid');
        Route::delete('invoices/{invoice}', [FreelanceController::class, 'destroyInvoice'])->name('invoices.destroy');

        Route::apiResource('job-applications', JobController::class)
            ->parameters(['job-applications' => 'jobApplication']);

        Route::get('learning-goals', [LearningController::class, 'index'])->name('learning-goals.index');
        Route::post('learning-goals', [LearningController::class, 'store'])->name('learning-goals.store');
        Route::patch('learning-goals/{learningGoal}', [LearningController::class, 'update'])->name('learning-goals.update');
        Route::delete('learning-goals/{learningGoal}', [LearningController::class, 'destroy'])->name('learning-goals.destroy');
        Route::post('learning-goals/{learningGoal}/logs', [LearningController::class, 'storeLog'])->name('learning-goals.logs.store');
    });
});
