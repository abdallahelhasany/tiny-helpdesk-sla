@extends('layouts.app')
@section('title', 'Tickets')
@section('content')
@php $staff = auth()->user()->isStaff(); @endphp
<div class="page-head">
    <div><h1>{{ $staff ? 'Tickets' : 'My tickets' }}</h1><p>{{ $tickets->total() }} {{ \Illuminate\Support\Str::plural('ticket', $tickets->total()) }} {{ array_filter($filters) ? 'match these filters' : 'in total' }}.</p></div>
    <a class="btn" href="{{ route('tickets.create') }}">New ticket</a>
</div>

<form method="get" class="filters">
    <div class="field grow"><label for="q">Search</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Subject or number"></div>
    <div class="field"><label for="status">State</label>
        <select id="status" name="status"><option value="">Any</option>@foreach(\App\Models\Ticket::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
    <div class="field"><label for="priority">Priority</label>
        <select id="priority" name="priority"><option value="">Any</option>@foreach(\App\Models\SlaPolicy::PRIORITIES as $p)<option value="{{ $p }}" @selected(($filters['priority'] ?? '') === $p)>{{ ucfirst($p) }}</option>@endforeach</select></div>
    @if($staff)
        <div class="field"><label for="sla">SLA</label>
            <select id="sla" name="sla"><option value="">Any</option><option value="breached" @selected(($filters['sla'] ?? '') === 'breached')>Breached</option><option value="at_risk" @selected(($filters['sla'] ?? '') === 'at_risk')>At risk</option></select></div>
        <div class="field"><label for="assignee">Assignee</label>
            <select id="assignee" name="assignee"><option value="">Anyone</option><option value="me" @selected(($filters['assignee'] ?? '') === 'me')>Me</option><option value="unassigned" @selected(($filters['assignee'] ?? '') === 'unassigned')>Unassigned</option>@foreach($agents as $a)<option value="{{ $a->id }}" @selected(($filters['assignee'] ?? '') === (string) $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    @endif
    <div class="actions"><button class="btn secondary" type="submit">Filter</button>@if(array_filter($filters))<a class="btn quiet" href="{{ route('tickets.index') }}">Clear</a>@endif</div>
</form>

<div class="card flush">
@if($tickets->isEmpty())
    <div class="empty">No tickets match. Try clearing a filter or open a new ticket.</div>
@else
<table>
    <thead><tr><th>Ticket</th><th>Priority</th><th>State</th>@if($staff)<th>Assignee</th><th>Response</th><th>Resolution</th>@else<th>Updated</th>@endif</tr></thead>
    <tbody>
    @foreach($tickets as $ticket)
        <tr>
            <td><a href="{{ route('tickets.show', $ticket) }}"><strong>{{ $ticket->number }}</strong> {{ $ticket->subject }}</a><div class="muted small">{{ $ticket->requester->name }} · opened {{ $ticket->created_at->diffForHumans() }}</div></td>
            <td>@include('partials.priority-badge', ['priority' => $ticket->priority])</td>
            <td><span class="badge {{ $ticket->isOpen() ? 'brand' : 'ok' }}">{{ ucfirst($ticket->status) }}</span>@if($ticket->reopened_count)<div class="muted small">reopened {{ $ticket->reopened_count }}x</div>@endif</td>
            @if($staff)
                <td>{{ $ticket->assignee?->name ?? '-' }}</td>
                <td>@include('partials.sla-clock', ['ticket' => $ticket, 'which' => 'response'])</td>
                <td>@include('partials.sla-clock', ['ticket' => $ticket, 'which' => 'resolution'])</td>
            @else
                <td class="muted">{{ $ticket->updated_at->diffForHumans() }}</td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
@endif
</div>
@include('partials.pager', ['paginator' => $tickets])
@endsection
