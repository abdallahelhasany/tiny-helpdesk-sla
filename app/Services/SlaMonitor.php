<?php

namespace App\Services;

use App\Events\SlaBreached;
use App\Events\SlaWarningReached;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Marks warning and breach states on running clocks and fires one event for each.
 * The timestamp columns are the memory: a state already marked never fires again.
 */
class SlaMonitor
{
    public function __construct(private readonly SlaClock $clock) {}

    /** @return array{checked: int, warnings: int, breaches: int} */
    public function scan(?CarbonInterface $now = null): array
    {
        $now ??= now();
        $result = ['checked' => 0, 'warnings' => 0, 'breaches' => 0];

        Ticket::query()
            ->where('status', Ticket::STATUS_OPEN)
            ->orderBy('id')
            ->select('id')
            ->chunkById(100, function ($chunk) use ($now, &$result) {
                foreach ($chunk as $row) {
                    $outcome = $this->checkTicket($row->id, $now);
                    $result['checked']++;
                    $result['warnings'] += $outcome['warnings'];
                    $result['breaches'] += $outcome['breaches'];
                }
            });

        return $result;
    }

    /**
     * Pass $warn = false when the caller is about to stop the clocks: a breach is still
     * recorded, but an "at risk" alert for a ticket being answered right now is noise.
     *
     * @return array{warnings: int, breaches: int}
     */
    public function checkTicket(int|Ticket $ticket, ?CarbonInterface $now = null, bool $warn = true): array
    {
        $now ??= now();
        $fired = [];

        $outcome = DB::transaction(function () use ($ticket, $now, $warn, &$fired) {
            $locked = Ticket::query()->with('policy')->lockForUpdate()->findOrFail($ticket instanceof Ticket ? $ticket->id : $ticket);
            $counts = ['warnings' => 0, 'breaches' => 0];

            foreach ([SlaClock::RESPONSE, SlaClock::RESOLUTION] as $clock) {
                if (! $this->clock->isRunning($locked, $clock)) {
                    continue;
                }
                $warnedColumn = $clock.'_warned_at';
                $breachedColumn = $clock.'_breached_at';
                $target = $this->clock->targetSeconds($locked, $clock);
                $elapsed = $this->clock->elapsedSeconds($locked, $clock, $now);
                $percent = round($elapsed * 100 / $target, 1);

                if ($locked->{$breachedColumn} === null && $elapsed >= $target) {
                    $locked->{$breachedColumn} = $now;
                    $locked->{$warnedColumn} ??= $now;
                    $this->log($locked, $clock.'_breached', ucfirst($clock).' target missed ('.$percent.'% used)');
                    $fired[] = new SlaBreached($locked, $clock);
                    $counts['breaches']++;
                } elseif ($warn && $locked->{$breachedColumn} === null && $locked->{$warnedColumn} === null
                    && $elapsed * 100 >= $locked->policy->warning_percent * $target) {
                    $locked->{$warnedColumn} = $now;
                    $this->log($locked, $clock.'_warning', ucfirst($clock).' at '.$percent.'% of target');
                    $fired[] = new SlaWarningReached($locked, $clock, $percent);
                    $counts['warnings']++;
                }
            }

            if ($locked->isDirty()) {
                $locked->save();
            }
            if ($ticket instanceof Ticket) {
                $ticket->setRawAttributes($locked->getAttributes(), true);
            }

            return $counts;
        });

        foreach ($fired as $event) {
            event($event);
        }

        return $outcome;
    }

    private function log(Ticket $ticket, string $type, string $detail): void
    {
        TicketEvent::create(['ticket_id' => $ticket->id, 'type' => $type, 'detail' => $detail]);
    }
}
