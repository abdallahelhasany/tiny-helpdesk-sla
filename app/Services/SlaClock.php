<?php

namespace App\Services;

use App\Models\Ticket;
use App\Support\BusinessCalendar;
use Carbon\CarbonInterface;

/**
 * The two SLA clocks of a ticket. All elapsed time is working time under the
 * ticket's policy calendar.
 *
 * Response clock: starts at creation, stops for good at the first agent reply.
 * Resolution clock: starts at creation, stops on resolve, and a reopen resumes it
 * with the working time already consumed carried over (never reset to zero).
 */
class SlaClock
{
    public const RESPONSE = 'response';

    public const RESOLUTION = 'resolution';

    public const OK = 'ok';

    public const WARNING = 'warning';

    public const BREACHED = 'breached';

    public const MET = 'met';

    public const MISSED = 'missed';

    public function calendar(Ticket $ticket): BusinessCalendar
    {
        return BusinessCalendar::forPolicy($ticket->policy);
    }

    public function start(Ticket $ticket, CarbonInterface $at): void
    {
        $calendar = $this->calendar($ticket);
        $ticket->response_due_at = $calendar->addSeconds($at, $ticket->response_target_minutes * 60);
        $ticket->resolution_started_at = $at;
        $ticket->resolution_consumed_seconds = 0;
        $ticket->resolution_due_at = $calendar->addSeconds($at, $ticket->resolution_target_minutes * 60);
    }

    public function targetSeconds(Ticket $ticket, string $clock): int
    {
        return ($clock === self::RESPONSE ? $ticket->response_target_minutes : $ticket->resolution_target_minutes) * 60;
    }

    public function elapsedSeconds(Ticket $ticket, string $clock, CarbonInterface $now): int
    {
        if ($clock === self::RESPONSE) {
            if ($ticket->first_response_at !== null) {
                return (int) $ticket->response_elapsed_seconds;
            }

            return $this->calendar($ticket)->secondsBetween($ticket->created_at, $now);
        }

        $running = $ticket->resolution_started_at !== null
            ? $this->calendar($ticket)->secondsBetween($ticket->resolution_started_at, $now)
            : 0;

        return (int) $ticket->resolution_consumed_seconds + $running;
    }

    public function isRunning(Ticket $ticket, string $clock): bool
    {
        return $clock === self::RESPONSE
            ? $ticket->first_response_at === null
            : $ticket->status === Ticket::STATUS_OPEN && $ticket->resolution_started_at !== null;
    }

    public function stopResponse(Ticket $ticket, CarbonInterface $at): void
    {
        if ($ticket->first_response_at !== null) {
            return;
        }
        $ticket->response_elapsed_seconds = $this->elapsedSeconds($ticket, self::RESPONSE, $at);
        $ticket->first_response_at = $at;
    }

    public function stopResolution(Ticket $ticket, CarbonInterface $at): void
    {
        if ($ticket->resolution_started_at === null) {
            return;
        }
        $ticket->resolution_consumed_seconds = $this->elapsedSeconds($ticket, self::RESOLUTION, $at);
        $ticket->resolution_started_at = null;
        $ticket->resolution_due_at = null;
    }

    /** Resume after a reopen: the remaining budget is the target minus what was already used. */
    public function resumeResolution(Ticket $ticket, CarbonInterface $at): void
    {
        $remaining = max(0, $this->targetSeconds($ticket, self::RESOLUTION) - (int) $ticket->resolution_consumed_seconds);
        $ticket->resolution_started_at = $at;
        $ticket->resolution_due_at = $this->calendar($ticket)->addSeconds($at, $remaining);
    }

    /** Recompute due dates after the ticket's targets changed (priority change). */
    public function recalculate(Ticket $ticket, CarbonInterface $now): void
    {
        $calendar = $this->calendar($ticket);
        $warning = $ticket->policy->warning_percent;

        if ($ticket->first_response_at === null) {
            $ticket->response_due_at = $calendar->addSeconds($ticket->created_at, $this->targetSeconds($ticket, self::RESPONSE));
            if ($ticket->response_breached_at === null && $ticket->response_warned_at !== null
                && $this->percent($ticket, self::RESPONSE, $now) < $warning) {
                $ticket->response_warned_at = null;
            }
        }

        if ($this->isRunning($ticket, self::RESOLUTION)) {
            $remaining = max(0, $this->targetSeconds($ticket, self::RESOLUTION) - (int) $ticket->resolution_consumed_seconds);
            $ticket->resolution_due_at = $calendar->addSeconds($ticket->resolution_started_at, $remaining);
            if ($ticket->resolution_breached_at === null && $ticket->resolution_warned_at !== null
                && $this->percent($ticket, self::RESOLUTION, $now) < $warning) {
                $ticket->resolution_warned_at = null;
            }
        }
    }

    public function percent(Ticket $ticket, string $clock, CarbonInterface $now): float
    {
        $target = $this->targetSeconds($ticket, $clock);

        return $target > 0 ? $this->elapsedSeconds($ticket, $clock, $now) * 100 / $target : 100.0;
    }

    /**
     * Display state of one clock.
     *
     * @return array{state: string, running: bool, percent: float, elapsed: int, target: int, remaining: int, due_at: ?CarbonInterface}
     */
    public function snapshot(Ticket $ticket, string $clock, CarbonInterface $now): array
    {
        $target = $this->targetSeconds($ticket, $clock);
        $elapsed = $this->elapsedSeconds($ticket, $clock, $now);
        $running = $this->isRunning($ticket, $clock);
        $breachedAt = $clock === self::RESPONSE ? $ticket->response_breached_at : $ticket->resolution_breached_at;
        $dueAt = $clock === self::RESPONSE ? $ticket->response_due_at : $ticket->resolution_due_at;

        if (! $running) {
            $state = $breachedAt !== null ? self::MISSED : self::MET;
        } elseif ($breachedAt !== null || $elapsed >= $target) {
            $state = self::BREACHED;
        } elseif ($elapsed * 100 >= $ticket->policy->warning_percent * $target) {
            $state = self::WARNING;
        } else {
            $state = self::OK;
        }

        return [
            'state' => $state,
            'running' => $running,
            'percent' => $target > 0 ? round($elapsed * 100 / $target, 1) : 100.0,
            'elapsed' => $elapsed,
            'target' => $target,
            'remaining' => $target - $elapsed,
            'due_at' => $dueAt,
        ];
    }
}
