<?php

namespace Tests\Unit;

use App\Support\BusinessCalendar;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BusinessCalendarTest extends TestCase
{
    private function weekdays(string $tz = 'UTC', string $start = '09:00', string $end = '17:00'): BusinessCalendar
    {
        return new BusinessCalendar($tz, [1, 2, 3, 4, 5], $start, $end);
    }

    private function at(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, 'UTC');
    }

    public function test_friday_five_pm_with_eight_business_hours_is_due_monday_afternoon(): void
    {
        $friday = $this->at('2026-12-04 17:00:00');
        $this->assertSame(5, $friday->dayOfWeekIso);

        $due = $this->weekdays()->addSeconds($friday, 8 * 3600);

        $this->assertSame('2026-12-07 17:00:00', $due->toDateTimeString());
    }

    public function test_work_that_starts_before_close_spills_into_the_next_working_day(): void
    {
        $due = $this->weekdays()->addSeconds($this->at('2026-12-04 16:00:00'), 3 * 3600);

        $this->assertSame('2026-12-07 11:00:00', $due->toDateTimeString());
    }

    public function test_a_ticket_opened_on_a_weekend_starts_counting_monday_morning(): void
    {
        $due = $this->weekdays()->addSeconds($this->at('2026-12-05 11:00:00'), 3600);

        $this->assertSame('2026-12-07 10:00:00', $due->toDateTimeString());
    }

    public function test_a_ticket_opened_before_opening_time_starts_at_opening(): void
    {
        $due = $this->weekdays()->addSeconds($this->at('2026-12-07 06:30:00'), 1800);

        $this->assertSame('2026-12-07 09:30:00', $due->toDateTimeString());
    }

    public function test_a_target_that_ends_exactly_at_closing_time_stays_on_the_same_day(): void
    {
        $due = $this->weekdays()->addSeconds($this->at('2026-12-07 09:00:00'), 8 * 3600);

        $this->assertSame('2026-12-07 17:00:00', $due->toDateTimeString());
    }

    public function test_multi_day_targets_skip_the_weekend(): void
    {
        // 24 working hours from Thursday 09:00: Thu 8h, Fri 8h, Mon 8h.
        $due = $this->weekdays()->addSeconds($this->at('2026-12-03 09:00:00'), 24 * 3600);

        $this->assertSame('2026-12-07 17:00:00', $due->toDateTimeString());
    }

    public function test_seconds_between_counts_only_working_time(): void
    {
        $calendar = $this->weekdays();

        $this->assertSame(3 * 3600, $calendar->secondsBetween($this->at("2026-12-04 15:00:00"), $this->at("2026-12-07 10:00:00")));
        $this->assertSame(8 * 3600, $calendar->secondsBetween($this->at('2026-12-04 00:00:00'), $this->at('2026-12-05 23:00:00')));
        $this->assertSame(0, $calendar->secondsBetween($this->at('2026-12-05 08:00:00'), $this->at('2026-12-06 20:00:00')));
        $this->assertSame(0, $calendar->secondsBetween($this->at('2026-12-07 12:00:00'), $this->at('2026-12-07 11:00:00')));
    }

    public function test_weekend_days_are_configurable(): void
    {
        // Sunday to Thursday working week.
        $calendar = new BusinessCalendar('UTC', [7, 1, 2, 3, 4], '09:00', '17:00');

        $due = $calendar->addSeconds($this->at('2026-12-03 16:00:00'), 2 * 3600);

        $this->assertSame('2026-12-06 10:00:00', $due->toDateTimeString());
        $this->assertSame(7, $due->dayOfWeekIso);
    }

    public function test_the_policy_timezone_decides_the_working_window(): void
    {
        $calendar = $this->weekdays('Africa/Cairo');

        // 09:00 Cairo (UTC+2 in December) is 07:00 UTC.
        $due = $calendar->addSeconds($this->at('2026-12-07 05:00:00'), 3600);

        $this->assertSame('2026-12-07 08:00:00', $due->toDateTimeString());
        $this->assertTrue($calendar->isWorkingTime($this->at('2026-12-07 07:30:00')));
        $this->assertFalse($calendar->isWorkingTime($this->at('2026-12-07 06:30:00')));
        $this->assertFalse($calendar->isWorkingTime($this->at('2026-12-07 15:00:00')));
    }

    public function test_subtract_is_the_inverse_of_add(): void
    {
        $calendar = $this->weekdays();
        $from = $this->at('2026-12-07 11:00:00');

        $back = $calendar->subtractSeconds($from, 5 * 3600);

        $this->assertSame('2026-12-04 14:00:00', $back->toDateTimeString());
        $this->assertSame(5 * 3600, $calendar->secondsBetween($back, $from));
        $this->assertSame($from->toDateTimeString(), $calendar->addSeconds($back, 5 * 3600)->toDateTimeString());
    }

    public function test_a_window_that_runs_to_midnight_is_supported(): void
    {
        $calendar = $this->weekdays('UTC', '08:00', '24:00');

        $this->assertSame("2026-12-04 23:00:00", $calendar->addSeconds($this->at("2026-12-04 22:00:00"), 3600)->toDateTimeString());
        $this->assertSame("2026-12-07 09:00:00", $calendar->addSeconds($this->at("2026-12-04 23:00:00"), 3600 + 3600)->toDateTimeString());
        $this->assertSame(16 * 3600, $calendar->dailySeconds());
    }

    public function test_an_empty_or_inverted_calendar_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BusinessCalendar('UTC', [], '09:00', '17:00');
    }

    public function test_an_inverted_day_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BusinessCalendar('UTC', [1], '17:00', '09:00');
    }

    public function test_duration_formatting(): void
    {
        $this->assertSame('45s', Duration::short(45));
        $this->assertSame('12m', Duration::short(720));
        $this->assertSame('2h 05m', Duration::short(7500));
        $this->assertSame('2d 3h', Duration::short(2 * 86400 + 3 * 3600));
        $this->assertSame('-5m', Duration::short(-300));
        $this->assertSame('-', Duration::short(null));
    }
}
