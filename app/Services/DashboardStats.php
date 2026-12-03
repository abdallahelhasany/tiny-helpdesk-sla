<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class DashboardStats
{
    /**
     * @return array{total: int, open: int, resolved: int, unassigned: int, breached: int, breach_rate: float, avg_response: ?float, avg_resolution: ?float, at_risk: int}
     */
    public function overview(?CarbonInterface $since = null): array
    {
        return $this->summarise($this->tickets($since), null);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function perAgent(?CarbonInterface $since = null): Collection
    {
        $tickets = $this->tickets($since);

        return User::query()->whereIn('role', [User::ROLE_ADMIN, User::ROLE_AGENT])->orderBy('name')->get()
            ->map(fn (User $agent) => ['agent' => $agent] + $this->summarise($tickets->where('assignee_id', $agent->id), $agent))
            ->values();
    }

    /** @return Collection<int, Ticket> */
    private function tickets(?CarbonInterface $since): Collection
    {
        return Ticket::query()->when($since, fn ($q) => $q->where('created_at', '>=', $since))->get();
    }

    /**
     * Breach rate: tickets that missed either target, over all tickets in scope.
     * Averages are working seconds: response over tickets that got a first response,
     * resolution over resolved tickets.
     *
     * @param  Collection<int, Ticket>  $tickets
     */
    private function summarise(Collection $tickets, ?User $agent): array
    {
        $total = $tickets->count();
        $breached = $tickets->filter(fn (Ticket $t) => $t->hasBreached())->count();
        $responded = $tickets->whereNotNull('first_response_at');
        $resolved = $tickets->where('status', Ticket::STATUS_RESOLVED);

        return [
            'total' => $total,
            'open' => $tickets->where('status', Ticket::STATUS_OPEN)->count(),
            'resolved' => $resolved->count(),
            'unassigned' => $tickets->whereNull('assignee_id')->where('status', Ticket::STATUS_OPEN)->count(),
            'breached' => $breached,
            'breach_rate' => $total > 0 ? round($breached * 100 / $total, 1) : 0.0,
            'avg_response' => $responded->isEmpty() ? null : round($responded->avg('response_elapsed_seconds'), 0),
            'avg_resolution' => $resolved->isEmpty() ? null : round($resolved->avg('resolution_consumed_seconds'), 0),
            'at_risk' => $tickets->filter(fn (Ticket $t) => $t->isOpen() && ! $t->hasBreached()
                && ($t->response_warned_at !== null || $t->resolution_warned_at !== null))->count(),
        ];
    }
}
