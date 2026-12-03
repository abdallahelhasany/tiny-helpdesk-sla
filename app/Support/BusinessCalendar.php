<?php

namespace App\Support;

use App\Models\SlaPolicy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Working-time arithmetic for one SLA policy: which weekdays count, and the daily
 * window (in the policy's timezone). All results are returned in UTC.
 */
final class BusinessCalendar
{
    private const MAX_DAYS = 4000;

    /** @param  list<int>  $days  ISO weekdays, 1 = Monday ... 7 = Sunday */
    public function __construct(
        public readonly string $timezone,
        public readonly array $days,
        public readonly string $dayStart,
        public readonly string $dayEnd,
    ) {
        if ($days === []) {
            throw new InvalidArgumentException('A business calendar needs at least one working day.');
        }
        if (self::minutesOfDay($dayEnd) <= self::minutesOfDay($dayStart)) {
            throw new InvalidArgumentException('The working day must end after it starts.');
        }
    }

    public static function forPolicy(SlaPolicy $policy): self
    {
        return new self(
            $policy->timezone,
            array_map('intval', $policy->business_days),
            $policy->day_start,
            $policy->day_end,
        );
    }

    public static function minutesOfDay(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }

    public function dailySeconds(): int
    {
        return (self::minutesOfDay($this->dayEnd) - self::minutesOfDay($this->dayStart)) * 60;
    }

    public function isWorkingDay(CarbonInterface $at): bool
    {
        return in_array($this->local($at)->dayOfWeekIso, $this->days, true);
    }

    /** True when the instant falls inside a working window. */
    public function isWorkingTime(CarbonInterface $at): bool
    {
        $local = $this->local($at);
        if (! in_array($local->dayOfWeekIso, $this->days, true)) {
            return false;
        }
        [$start, $end] = $this->window($local->startOfDay());

        return $local >= $start && $local < $end;
    }

    /** Working seconds that elapse between two instants. */
    public function secondsBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $from = $this->local($from);
        $to = $this->local($to);
        if ($to <= $from) {
            return 0;
        }

        $total = 0;
        $day = $from->startOfDay();
        $guard = 0;
        while ($day <= $to) {
            if (in_array($day->dayOfWeekIso, $this->days, true)) {
                [$ws, $we] = $this->window($day);
                $start = $ws > $from ? $ws : $from;
                $end = $we < $to ? $we : $to;
                if ($end > $start) {
                    $total += $end->getTimestamp() - $start->getTimestamp();
                }
            }
            $day = $day->addDay()->startOfDay();
            $this->guard(++$guard);
        }

        return $total;
    }

    /** The instant at which $seconds of working time will have elapsed after $from. */
    public function addSeconds(CarbonInterface $from, int $seconds): CarbonImmutable
    {
        $cursor = $this->local($from);
        if ($seconds <= 0) {
            return $cursor->utc();
        }

        $day = $cursor->startOfDay();
        $guard = 0;
        while (true) {
            if (in_array($day->dayOfWeekIso, $this->days, true)) {
                [$ws, $we] = $this->window($day);
                $start = $ws > $cursor ? $ws : $cursor;
                if ($we > $start) {
                    $available = $we->getTimestamp() - $start->getTimestamp();
                    if ($seconds <= $available) {
                        return $start->addSeconds($seconds)->utc();
                    }
                    $seconds -= $available;
                }
            }
            $day = $day->addDay()->startOfDay();
            $this->guard(++$guard);
        }
    }

    /** The instant at which $seconds of working time remain until $from (inverse of addSeconds). */
    public function subtractSeconds(CarbonInterface $from, int $seconds): CarbonImmutable
    {
        $cursor = $this->local($from);
        if ($seconds <= 0) {
            return $cursor->utc();
        }

        $day = $cursor->startOfDay();
        $guard = 0;
        while (true) {
            if (in_array($day->dayOfWeekIso, $this->days, true)) {
                [$ws, $we] = $this->window($day);
                $end = $we < $cursor ? $we : $cursor;
                if ($end > $ws) {
                    $available = $end->getTimestamp() - $ws->getTimestamp();
                    if ($seconds <= $available) {
                        return $end->subSeconds($seconds)->utc();
                    }
                    $seconds -= $available;
                }
            }
            $day = $day->subDay()->startOfDay();
            $this->guard(++$guard);
        }
    }

    private function local(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone($this->timezone);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function window(CarbonImmutable $day): array
    {
        $start = self::minutesOfDay($this->dayStart);
        $end = self::minutesOfDay($this->dayEnd);

        return [
            $day->setTime(intdiv($start, 60), $start % 60),
            $end >= 1440 ? $day->addDay()->startOfDay() : $day->setTime(intdiv($end, 60), $end % 60),
        ];
    }

    private function guard(int $iterations): void
    {
        if ($iterations > self::MAX_DAYS) {
            throw new InvalidArgumentException('Working-time calculation ran past its safety limit.');
        }
    }
}
