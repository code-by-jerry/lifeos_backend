<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Money\Queries\ReportQuery;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReportController extends Controller
{
    public function monthlySummary(Request $request, ReportQuery $reportQuery): JsonResponse
    {
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $month = (string) $request->query('month', now($timezone)->format('Y-m'));

        $validator = Validator::make(['month' => $month], [
            'month' => ['required', 'date_format:Y-m'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $reportQuery->monthlySummary($user, $month),
        ]);
    }

    public function spendingByCategory(Request $request, ReportQuery $reportQuery): JsonResponse
    {
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $from = (string) $request->query('from', now($timezone)->startOfMonth()->toDateString());
        $to = (string) $request->query('to', now($timezone)->endOfMonth()->toDateString());

        $validator = Validator::make(['from' => $from, 'to' => $to], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $reportQuery->spendingByCategory($user, $from, $to),
        ]);
    }

    public function cashFlow(Request $request, ReportQuery $reportQuery): JsonResponse
    {
        $timezone = (string) $request->attributes->get('timezone', config('lifeos.default_timezone'));
        $from = (string) $request->query('from', now($timezone)->startOfMonth()->toDateString());
        $to = (string) $request->query('to', now($timezone)->endOfMonth()->toDateString());
        $interval = (string) $request->query('interval', 'day');

        $validator = Validator::make(['from' => $from, 'to' => $to, 'interval' => $interval], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'interval' => ['required', Rule::in(['day', 'week', 'month'])],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $reportQuery->cashFlow($user, $from, $to, $interval),
        ]);
    }

    public function netWorth(Request $request, ReportQuery $reportQuery): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $reportQuery->netWorth($user),
        ]);
    }
}
