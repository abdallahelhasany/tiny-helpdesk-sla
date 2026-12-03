<?php

namespace App\Http\Controllers;

use App\Actions\AddReply;
use App\Actions\AssignTicket;
use App\Actions\ChangeTicketPriority;
use App\Actions\OpenTicket;
use App\Actions\ReopenTicket;
use App\Actions\ResolveTicket;
use App\Http\Requests\AssignTicketRequest;
use App\Http\Requests\ChangePriorityRequest;
use App\Http\Requests\StoreReplyRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Ticket::class);
        $user = $request->user();

        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', Ticket::STATUSES)],
            'priority' => ['nullable', 'in:'.implode(',', SlaPolicy::PRIORITIES)],
            'sla' => ['nullable', 'in:breached,at_risk'],
            'assignee' => ['nullable', 'string', 'max:20'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $tickets = Ticket::query()
            ->with(['requester', 'assignee', 'policy'])
            ->visibleTo($user)
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['priority'] ?? null, fn (Builder $q, $v) => $q->where('priority', $v))
            ->when($user->isStaff() ? ($filters['sla'] ?? null) : null, fn (Builder $q, $v) => $v === 'breached' ? $q->breached() : $q->atRisk())
            ->when($user->isStaff() ? ($filters['assignee'] ?? null) : null, function (Builder $q, $v) use ($user) {
                return match (true) {
                    $v === 'unassigned' => $q->whereNull('assignee_id'),
                    $v === 'me' => $q->where('assignee_id', $user->id),
                    ctype_digit($v) => $q->where('assignee_id', (int) $v),
                    default => $q,
                };
            })
            ->when($filters['q'] ?? null, fn (Builder $q, $v) => $q->where(fn (Builder $w) => $w->where('subject', 'like', '%'.$v.'%')->orWhere('number', 'like', '%'.$v.'%')))
            ->orderByRaw("case when status = 'open' then 0 else 1 end")
            ->orderByRaw('coalesce(resolution_due_at, response_due_at) asc')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tickets.index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'agents' => User::query()->whereIn('role', [User::ROLE_ADMIN, User::ROLE_AGENT])->orderBy('name')->get(),
            'clock' => app(SlaClock::class),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Ticket::class);

        return view('tickets.create', [
            'customers' => $request->user()->isStaff() ? User::query()->where('role', User::ROLE_CUSTOMER)->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(StoreTicketRequest $request, OpenTicket $open): RedirectResponse
    {
        $user = $request->user();
        $requester = $user->isStaff() && $request->filled('requester_id')
            ? User::findOrFail($request->integer('requester_id'))
            : $user;
        if ($user->isStaff() && $requester->id === $user->id) {
            return back()->withInput()->withErrors(['requester_id' => 'Choose the customer this ticket is for.']);
        }

        $ticket = $open->handle($requester, $request->safe()->only(['subject', 'body', 'priority']), null, $user);

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket '.$ticket->number.' opened. The SLA clocks are running.');
    }

    public function show(Request $request, Ticket $ticket, SlaClock $clock): View
    {
        $this->authorize('view', $ticket);
        $ticket->load(['requester', 'assignee', 'policy', 'firstResponder']);
        $user = $request->user();

        return view('tickets.show', [
            'ticket' => $ticket,
            'replies' => $ticket->visibleRepliesFor($user),
            'events' => $user->isStaff() ? $ticket->events()->with('actor')->get() : collect(),
            'agents' => User::query()->whereIn('role', [User::ROLE_ADMIN, User::ROLE_AGENT])->orderBy('name')->get(),
            'clock' => $clock,
        ]);
    }

    public function reply(StoreReplyRequest $request, Ticket $ticket, AddReply $addReply): RedirectResponse
    {
        $addReply->handle($ticket, $request->user(), $request->validated('body'), $request->boolean('internal'));

        return redirect()->route('tickets.show', $ticket)->with('status', $request->boolean('internal') ? 'Internal note added.' : 'Reply sent.');
    }

    public function assign(AssignTicketRequest $request, Ticket $ticket, AssignTicket $assign): RedirectResponse
    {
        $assignee = $request->filled('assignee_id') ? User::findOrFail($request->integer('assignee_id')) : null;
        $assign->handle($ticket, $request->user(), $assignee);

        return redirect()->route('tickets.show', $ticket)->with('status', $assignee ? 'Assigned to '.$assignee->name.'.' : 'Ticket unassigned.');
    }

    public function priority(ChangePriorityRequest $request, Ticket $ticket, ChangeTicketPriority $change): RedirectResponse
    {
        $change->handle($ticket, $request->user(), $request->validated('priority'));

        return redirect()->route('tickets.show', $ticket)->with('status', 'Priority updated and SLA targets recalculated.');
    }

    public function resolve(Request $request, Ticket $ticket, ResolveTicket $resolve): RedirectResponse
    {
        $this->authorize('manage', $ticket);
        $resolve->handle($ticket, $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket resolved. The clocks have stopped.');
    }

    public function reopen(Request $request, Ticket $ticket, ReopenTicket $reopen): RedirectResponse
    {
        $this->authorize('manage', $ticket);
        $reopen->handle($ticket, $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', 'Ticket reopened. The resolution clock resumed where it stopped.');
    }
}
