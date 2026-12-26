<?php

namespace App\Services\RecurringExpense;

use App\Models\RecurringExpense;
use App\Models\Setting;
use Carbon\Carbon;
use DateTimeZone;

class RecurringExpenseScheduleCalculator
{
    public function resolveTimezone(?string $tenantId = null, ?string $preferred = null): string
    {
        if (is_string($preferred) && $this->isValidTimezone(trim($preferred))) {
            return trim($preferred);
        }

        if ($tenantId) {
            try {
                $settings = Setting::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereIn('key', ['timezone', 'store_timezone', 'default_timezone'])
                    ->pluck('value', 'key');

                foreach (['timezone', 'store_timezone', 'default_timezone'] as $key) {
                    $candidate = $settings->get($key);
                    if (is_string($candidate) && $this->isValidTimezone(trim($candidate))) {
                        return trim($candidate);
                    }
                }
            } catch (\Throwable) {
                // Fall back to application timezone cleanly.
            }
        }

        $appTz = (string) config('app.timezone', 'UTC');

        return $this->isValidTimezone($appTz) ? $appTz : 'UTC';
    }

    public function isValidTimezone(string $timezone): bool
    {
        static $validSet = null;
        if ($validSet === null) {
            $validSet = array_flip(DateTimeZone::listIdentifiers());
        }

        return $timezone !== '' && isset($validSet[$timezone]);
    }

    public function computeLocalToday(string $timezone, ?Carbon $now = null): string
    {
        $tz = $this->isValidTimezone($timezone) ? $timezone : 'UTC';

        return ($now ? $now->copy() : Carbon::now('UTC'))
            ->setTimezone($tz)
            ->toDateString();
    }

    /**
     * Compute the first scheduled occurrence date on or after max(start_date, notBeforeDate),
     * respecting optional end_date, month-end clamping, and leap-year rules.
     */
    public function computeFirstOccurrence(RecurringExpense $schedule, ?string $notBeforeDate = null): ?string
    {
        $startStr = $this->toDateString($schedule->start_date);
        $endStr = $schedule->end_date ? $this->toDateString($schedule->end_date) : null;

        if (! $startStr) {
            return null;
        }

        $anchor = $startStr;
        if ($notBeforeDate !== null && $notBeforeDate > $anchor) {
            $anchor = $notBeforeDate;
        }

        if ($endStr !== null && $anchor > $endStr) {
            return null;
        }

        $anchorCarbon = Carbon::createFromFormat('Y-m-d', $anchor, 'UTC')->startOfDay();
        $candidate = match ($schedule->frequency) {
            RecurringExpense::FREQUENCY_DAILY => $anchorCarbon->copy(),
            RecurringExpense::FREQUENCY_WEEKLY => $this->firstWeeklyOnOrAfter(
                $anchorCarbon,
                (int) ($schedule->day_of_week ?? $anchorCarbon->dayOfWeek)
            ),
            RecurringExpense::FREQUENCY_MONTHLY => $this->firstMonthlyOnOrAfter(
                $anchorCarbon,
                (int) ($schedule->day_of_month ?? $anchorCarbon->day)
            ),
            RecurringExpense::FREQUENCY_YEARLY => $this->firstYearlyOnOrAfter(
                $anchorCarbon,
                (int) ($schedule->month_of_year ?? $anchorCarbon->month),
                (int) ($schedule->day_of_month ?? $anchorCarbon->day)
            ),
            default => null,
        };

        if (! $candidate) {
            return null;
        }

        $candidateStr = $candidate->toDateString();
        if ($endStr !== null && $candidateStr > $endStr) {
            return null;
        }

        return $candidateStr;
    }

    /**
     * Compute the next scheduled occurrence strictly after a given occurrence date,
     * preserving the schedule's configured day_of_month / month_of_year / day_of_week.
     */
    public function computeNextOccurrenceAfter(RecurringExpense $schedule, string $currentOccurrenceDate): ?string
    {
        $current = Carbon::createFromFormat('Y-m-d', $currentOccurrenceDate, 'UTC')->startOfDay();
        $endStr = $schedule->end_date ? $this->toDateString($schedule->end_date) : null;

        $next = match ($schedule->frequency) {
            RecurringExpense::FREQUENCY_DAILY => $current->copy()->addDay(),
            RecurringExpense::FREQUENCY_WEEKLY => $current->copy()->addDays(7),
            RecurringExpense::FREQUENCY_MONTHLY => $this->clampedMonthDate(
                (int) $current->copy()->startOfMonth()->addMonth()->year,
                (int) $current->copy()->startOfMonth()->addMonth()->month,
                (int) ($schedule->day_of_month ?? $current->day)
            ),
            RecurringExpense::FREQUENCY_YEARLY => $this->clampedMonthDate(
                (int) $current->year + 1,
                (int) ($schedule->month_of_year ?? $current->month),
                (int) ($schedule->day_of_month ?? $current->day)
            ),
            default => null,
        };

        if (! $next) {
            return null;
        }

        $nextStr = $next->toDateString();
        if ($endStr !== null && $nextStr > $endStr) {
            return null;
        }

        return $nextStr;
    }

    public function isWithinActiveBounds(RecurringExpense $schedule, string $occurrenceDate): bool
    {
        $startStr = $this->toDateString($schedule->start_date);
        $endStr = $schedule->end_date ? $this->toDateString($schedule->end_date) : null;

        if (! $startStr || $occurrenceDate < $startStr) {
            return false;
        }

        if ($endStr !== null && $occurrenceDate > $endStr) {
            return false;
        }

        return true;
    }

    public function isOccurrenceDue(RecurringExpense $schedule, string $occurrenceDate, ?Carbon $now = null): bool
    {
        if (! $this->isWithinActiveBounds($schedule, $occurrenceDate)) {
            return false;
        }

        $localToday = $this->computeLocalToday((string) $schedule->timezone, $now);

        return $occurrenceDate <= $localToday;
    }

    private function firstWeeklyOnOrAfter(Carbon $anchor, int $targetDow): Carbon
    {
        $targetDow = max(0, min(6, $targetDow));
        $currentDow = (int) $anchor->dayOfWeek;
        $delta = ($targetDow - $currentDow + 7) % 7;

        return $anchor->copy()->addDays($delta);
    }

    private function firstMonthlyOnOrAfter(Carbon $anchor, int $targetDay): Carbon
    {
        $candidate = $this->clampedMonthDate((int) $anchor->year, (int) $anchor->month, $targetDay);
        if ($candidate->lt($anchor)) {
            $nextMonth = $anchor->copy()->startOfMonth()->addMonth();
            $candidate = $this->clampedMonthDate((int) $nextMonth->year, (int) $nextMonth->month, $targetDay);
        }

        return $candidate;
    }

    private function firstYearlyOnOrAfter(Carbon $anchor, int $targetMonth, int $targetDay): Carbon
    {
        $targetMonth = max(1, min(12, $targetMonth));
        $candidate = $this->clampedMonthDate((int) $anchor->year, $targetMonth, $targetDay);
        if ($candidate->lt($anchor)) {
            $candidate = $this->clampedMonthDate((int) $anchor->year + 1, $targetMonth, $targetDay);
        }

        return $candidate;
    }

    /**
     * Build a calendar date clamped safely to the last day of that year/month
     * (handles Feb 28/29 leap years and 28/29/30/31 month-end schedules).
     */
    public function clampedMonthDate(int $year, int $month, int $desiredDay): Carbon
    {
        $month = max(1, min(12, $month));
        $firstOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, 'UTC');
        $daysInMonth = (int) $firstOfMonth->daysInMonth;
        $clampedDay = max(1, min($desiredDay, $daysInMonth));

        return Carbon::create($year, $month, $clampedDay, 0, 0, 0, 'UTC');
    }

    public function toDateString(mixed $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }
        if ($date instanceof Carbon || $date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return Carbon::parse((string) $date, 'UTC')->toDateString();
    }
}
