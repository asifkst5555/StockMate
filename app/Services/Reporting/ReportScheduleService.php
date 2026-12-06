<?php

namespace App\Services\Reporting;

use App\Models\ReportSchedule;
use App\Models\ReportTemplate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ReportScheduleService
{
    public function __construct(
        private ReportAuthorizationService $authService,
        private CustomExportService $exportService
    ) {
    }

    public function create(User $actor, int $storeId, int $templateId, array $data): ReportSchedule
    {
        $store = $this->authService->assertUserBelongsToStore($actor, $storeId);
        $template = ReportTemplate::withoutGlobalScope('tenant')->findOrFail($templateId);
        if (! $this->authService->canViewTemplate($template, $actor) || (int) $template->store_id !== (int) $store->id) {
            throw new AuthorizationException('Not authorized to schedule this template for this store.');
        }

        $frequency = (string) ($data['frequency'] ?? 'daily');
        if (! in_array($frequency, ['daily', 'weekly', 'monthly'], true)) {
            throw new UnprocessableEntityHttpException("Invalid schedule frequency: {$frequency}");
        }

        $runAt = (string) ($data['run_at'] ?? '08:00');
        $format = (string) ($data['format'] ?? 'xlsx');

        return ReportSchedule::create([
            'tenant_id' => $store->tenant_id,
            'store_id' => $store->id,
            'user_id' => $actor->id,
            'report_template_id' => $template->id,
            'frequency' => $frequency,
            'run_at' => $runAt,
            'day_of_week' => $data['day_of_week'] ?? null,
            'day_of_month' => $data['day_of_month'] ?? null,
            'format' => $format,
            'recipients_json' => $data['recipients_json'] ?? [],
            'is_active' => $data['is_active'] ?? true,
            'next_run_at' => $data['next_run_at'] ?? $this->computeNextRunAt($frequency, $runAt, Carbon::now()),
        ]);
    }

    public function dispatchDueSchedules(?Carbon $now = null): int
    {
        $now = $now ?? Carbon::now();
        $dueSchedules = ReportSchedule::withoutGlobalScope('tenant')
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('next_run_at')->orWhere('next_run_at', '<=', $now);
            })
            ->get();

        $dispatched = 0;

        foreach ($dueSchedules as $schedule) {
            $window = $this->computeRunWindow($schedule->frequency, $now);

            $executed = DB::transaction(function () use ($schedule, $window, $now) {
                $locked = ReportSchedule::withoutGlobalScope('tenant')
                    ->whereKey($schedule->id)
                    ->lockForUpdate()
                    ->first();

                if (! $locked || ! $locked->is_active || $locked->last_run_window === $window) {
                    return false;
                }

                $owner = User::withoutGlobalScope('tenant')->find($locked->user_id);
                $template = ReportTemplate::withoutGlobalScope('tenant')->find($locked->report_template_id);
                if (! $owner || ! $template || ! $this->authService->canViewTemplate($template, $owner)) {
                    return false;
                }

                $this->exportService->requestExport(
                    $owner,
                    (int) $locked->store_id,
                    $template->module,
                    $locked->format,
                    $template->config_json ?? [],
                    $template->id,
                    false,
                    "sched_{$locked->id}_{$window}"
                );

                $locked->update([
                    'last_run_at' => $now,
                    'last_run_window' => $window,
                    'next_run_at' => $this->computeNextRunAt($locked->frequency, $locked->run_at, $now),
                ]);

                return true;
            });

            if ($executed) {
                $dispatched++;
            }
        }

        return $dispatched;
    }

    public function computeRunWindow(string $frequency, Carbon $at): string
    {
        return match ($frequency) {
            'weekly' => $at->format('o-\WW'),
            'monthly' => $at->format('Y-m'),
            default => $at->format('Y-m-d'),
        };
    }

    public function computeNextRunAt(string $frequency, string $runAt, Carbon $from): Carbon
    {
        [$hour, $minute] = array_pad(explode(':', $runAt), 2, '00');
        $next = $from->copy()->setTime((int) $hour, (int) $minute, 0);

        if ($frequency === 'weekly') {
            return $next->addWeek();
        }
        if ($frequency === 'monthly') {
            return $next->addMonth();
        }

        return $next->addDay();
    }
}
