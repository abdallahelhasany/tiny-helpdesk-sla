<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\DashboardStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public const RANGES = ['7' => 'Last 7 days', '30' => 'Last 30 days', 'all' => 'All time'];

    public function __invoke(Request $request, DashboardStats $stats): View
    {
        abort_unless($request->user()->isStaff(), 403);
        $range = $request->query('range', 'all');
        abort_unless(array_key_exists((string) $range, self::RANGES), 404);
        $since = $range === 'all' ? null : now()->subDays((int) $range);

        return view('dashboard.index', [
            'overview' => $stats->overview($since),
            'agents' => $stats->perAgent($since),
            'range' => (string) $range,
            'ranges' => self::RANGES,
            'attention' => Ticket::query()->with(['requester', 'assignee', 'policy'])
                ->where('status', Ticket::STATUS_OPEN)
                ->where(fn ($q) => $q->breached()->orWhere(fn ($w) => $w->whereNotNull('response_warned_at')->orWhereNotNull('resolution_warned_at')))
                ->orderByRaw('coalesce(resolution_due_at, response_due_at) asc')->limit(8)->get(),
            'clock' => app(\App\Services\SlaClock::class),
        ]);
    }
}
