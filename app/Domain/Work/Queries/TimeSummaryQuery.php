<?php

declare(strict_types=1);

namespace App\Domain\Work\Queries;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class TimeSummaryQuery
{
    /**
     * Summarize logged time (completed entries) in integer seconds by project.
     *
     * @return array{
     *     from: string,
     *     to: string,
     *     total_seconds: int,
     *     billable_seconds: int,
     *     by_project: list<array<string, mixed>>
     * }
     */
    public function forRange(User $user, string $from, string $to, string $timezone): array
    {
        $fromUtc = Carbon::createFromFormat('Y-m-d', $from, $timezone)->startOfDay()->utc();
        $toUtc = Carbon::createFromFormat('Y-m-d', $to, $timezone)->endOfDay()->utc();

        $rows = DB::table('time_entries')
            ->join('projects', 'time_entries.project_id', '=', 'projects.id')
            ->selectRaw('
                projects.ulid AS project_ulid,
                projects.name AS project_name,
                projects.color AS project_color,
                COALESCE(SUM(time_entries.duration_seconds), 0) AS total_seconds,
                COALESCE(SUM(CASE WHEN time_entries.billable THEN time_entries.duration_seconds ELSE 0 END), 0) AS billable_seconds,
                COUNT(*) AS entry_count
            ')
            ->where('time_entries.user_id', $user->id)
            ->whereNull('time_entries.deleted_at')
            ->whereNotNull('time_entries.ended_at')
            ->whereBetween('time_entries.started_at', [$fromUtc, $toUtc])
            ->groupBy('projects.ulid', 'projects.name', 'projects.color')
            ->orderByDesc('total_seconds')
            ->get();

        $totalSeconds = 0;
        $billableSeconds = 0;
        $byProject = [];

        foreach ($rows as $row) {
            $projTotal = (int) $row->total_seconds;
            $projBillable = (int) $row->billable_seconds;
            $totalSeconds += $projTotal;
            $billableSeconds += $projBillable;

            $byProject[] = [
                'project' => [
                    'id' => (string) $row->project_ulid,
                    'name' => (string) $row->project_name,
                    'color' => $row->project_color,
                ],
                'total_seconds' => $projTotal,
                'billable_seconds' => $projBillable,
                'entry_count' => (int) $row->entry_count,
            ];
        }

        return [
            'from' => $from,
            'to' => $to,
            'total_seconds' => $totalSeconds,
            'billable_seconds' => $billableSeconds,
            'by_project' => $byProject,
        ];
    }
}
