<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Loans\Actions\RecordLoanPayment;
use App\Domain\Loans\Enums\LoanStatus;
use App\Domain\Loans\Enums\PayoffStrategy;
use App\Domain\Loans\Models\Loan;
use App\Domain\Loans\Services\AmortizationCalculator;
use App\Domain\Loans\Services\PayoffPlanner;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Loans\RecordLoanPaymentRequest;
use App\Http\Requests\Api\V1\Loans\StoreLoanRequest;
use App\Http\Requests\Api\V1\Loans\UpdateLoanRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LoanController extends Controller
{
    public function index(Request $request, AmortizationCalculator $calculator): JsonResponse
    {
        Gate::authorize('viewAny', Loan::class);

        $query = Loan::query()->orderBy('status')->orderBy('emi_day');

        if ($request->filled('filter.status')) {
            $query->where('status', (string) $request->input('filter.status'));
        }

        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $today = now($timezone);

        $data = $query->get()->map(fn (Loan $loan): array => $this->serializeLoan($loan, $calculator, $today));

        return response()->json([
            'data' => $data,
        ]);
    }

    public function store(StoreLoanRequest $request, AmortizationCalculator $calculator): JsonResponse
    {
        Gate::authorize('create', Loan::class);

        $validated = $request->validated();
        $principal = (int) $validated['principal'];
        $rateBps = (int) $validated['interest_rate_bps'];
        $tenure = (int) $validated['tenure_months'];

        $emiAmount = isset($validated['emi_amount'])
            ? (int) $validated['emi_amount']
            : $calculator->calculateEmi($principal, $rateBps, $tenure);

        $loan = Loan::query()->create([
            'lender' => $validated['lender'],
            'principal' => $principal,
            'interest_rate_bps' => $rateBps,
            'emi_amount' => $emiAmount,
            'emi_day' => (int) $validated['emi_day'],
            'tenure_months' => $tenure,
            'start_date' => $validated['start_date'],
            'status' => LoanStatus::Active,
            'notes' => $validated['notes'] ?? null,
        ]);

        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));

        return response()->json([
            'data' => $this->serializeLoan($loan, $calculator, now($timezone)),
        ], 201);
    }

    public function show(Request $request, Loan $loan, AmortizationCalculator $calculator): JsonResponse
    {
        Gate::authorize('view', $loan);

        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $payload = $this->serializeLoan($loan, $calculator, now($timezone));
        $payload['payments'] = $loan->payments()
            ->with('transaction')
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($payment): array => [
                'id' => $payment->ulid,
                'paid_on' => $payment->paid_on->format('Y-m-d'),
                'amount' => $payment->amount,
                'principal_part' => $payment->principal_part,
                'interest_part' => $payment->interest_part,
                'transaction_id' => $payment->transaction?->ulid,
            ]);

        return response()->json([
            'data' => $payload,
        ]);
    }

    public function update(UpdateLoanRequest $request, Loan $loan, AmortizationCalculator $calculator): JsonResponse
    {
        Gate::authorize('update', $loan);

        $loan->fill($request->validated())->save();
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));

        return response()->json([
            'data' => $this->serializeLoan($loan, $calculator, now($timezone)),
        ]);
    }

    public function destroy(Loan $loan): JsonResponse
    {
        Gate::authorize('delete', $loan);

        $loan->delete();

        return response()->json([
            'data' => [
                'message' => 'Loan deleted successfully.',
            ],
        ]);
    }

    public function schedule(Loan $loan, AmortizationCalculator $calculator): JsonResponse
    {
        Gate::authorize('view', $loan);

        $schedule = $calculator->schedule($loan);
        $totalInterest = array_sum(array_column($schedule, 'interest_part'));

        return response()->json([
            'data' => [
                'loan_id' => $loan->ulid,
                'principal_amount' => $loan->principal,
                'total_interest_amount' => $totalInterest,
                'total_payable_amount' => $loan->principal + $totalInterest,
                'schedule' => $schedule,
            ],
        ]);
    }

    public function recordPayment(
        RecordLoanPaymentRequest $request,
        Loan $loan,
        RecordLoanPayment $action,
        AmortizationCalculator $calculator,
    ): JsonResponse {
        Gate::authorize('update', $loan);

        /** @var User $user */
        $user = $request->user();
        $payment = $action->handle($user, $loan, $request->validated());
        $payment->load('transaction');

        return response()->json([
            'data' => [
                'id' => $payment->ulid,
                'loan_id' => $loan->ulid,
                'paid_on' => $payment->paid_on->format('Y-m-d'),
                'amount' => $payment->amount,
                'principal_part' => $payment->principal_part,
                'interest_part' => $payment->interest_part,
                'transaction_id' => $payment->transaction?->ulid,
                'outstanding_balance' => $calculator->outstandingBalance($loan->fresh() ?? $loan),
                'loan_status' => ($loan->fresh() ?? $loan)->status->value,
            ],
        ], 201);
    }

    public function payoffPlan(Request $request, PayoffPlanner $planner): JsonResponse
    {
        Gate::authorize('viewAny', Loan::class);

        $strategyInput = (string) $request->query('strategy', 'avalanche');
        $extra = (int) $request->query('extra', 0);

        $validator = Validator::make([
            'strategy' => $strategyInput,
            'extra' => $extra,
        ], [
            'strategy' => ['required', Rule::enum(PayoffStrategy::class)],
            'extra' => ['required', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $strategy = PayoffStrategy::from($strategyInput);
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));

        $activeLoans = Loan::query()
            ->where('status', LoanStatus::Active)
            ->get();

        return response()->json([
            'data' => $planner->simulate($activeLoans, $strategy, $extra, now($timezone)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeLoan(Loan $loan, AmortizationCalculator $calculator, Carbon $today): array
    {
        return [
            'id' => $loan->ulid,
            'lender' => $loan->lender,
            'principal' => $loan->principal,
            'interest_rate_bps' => $loan->interest_rate_bps,
            'emi_amount' => $loan->emi_amount,
            'emi_day' => $loan->emi_day,
            'tenure_months' => $loan->tenure_months,
            'start_date' => $loan->start_date->format('Y-m-d'),
            'status' => $loan->status->value,
            'notes' => $loan->notes,
            'outstanding_balance' => $calculator->outstandingBalance($loan),
            'next_emi_date' => $calculator->nextEmiDate($loan, $today),
            'created_at' => $loan->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $loan->updated_at?->utc()->toIso8601ZuluString(),
            'deleted_at' => $loan->deleted_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
