<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Freelance\Models\Client;
use App\Domain\Freelance\Models\Invoice;
use App\Domain\Freelance\Policies\ClientPolicy;
use App\Domain\Freelance\Policies\InvoicePolicy;
use App\Domain\Jobs\Models\JobApplication;
use App\Domain\Jobs\Policies\JobApplicationPolicy;
use App\Domain\Learning\Models\LearningGoal;
use App\Domain\Learning\Policies\LearningGoalPolicy;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Policies\LoanPolicy;
use App\Domain\Money\Models\Account;
use App\Domain\Money\Models\Budget;
use App\Domain\Money\Models\Category;
use App\Domain\Money\Models\Transaction;
use App\Domain\Money\Policies\AccountPolicy;
use App\Domain\Money\Policies\BudgetPolicy;
use App\Domain\Money\Policies\CategoryPolicy;
use App\Domain\Money\Policies\TransactionPolicy;
use App\Domain\Planner\Models\Task;
use App\Domain\Planner\Policies\TaskPolicy;
use App\Domain\Savings\Models\SavingsGoal;
use App\Domain\Savings\Policies\SavingsGoalPolicy;
use App\Domain\Work\Models\Project;
use App\Domain\Work\Models\TimeEntry;
use App\Domain\Work\Policies\ProjectPolicy;
use App\Domain\Work\Policies\TimeEntryPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Account::class, AccountPolicy::class);
        Gate::policy(Budget::class, BudgetPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Client::class, ClientPolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(JobApplication::class, JobApplicationPolicy::class);
        Gate::policy(LearningGoal::class, LearningGoalPolicy::class);
        Gate::policy(Loan::class, LoanPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(SavingsGoal::class, SavingsGoalPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(TimeEntry::class, TimeEntryPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);

        RateLimiter::for('auth', function (Request $request): array {
            $email = Str::lower((string) $request->input('email', ''));

            return [
                Limit::perMinute(10)->by($request->ip().'|'.$email),
                Limit::perMinute(30)->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('api', function (Request $request): Limit {
            return Limit::perMinute(120)->by(
                $request->user()?->ulid ?: (string) $request->ip(),
            );
        });
    }
}
