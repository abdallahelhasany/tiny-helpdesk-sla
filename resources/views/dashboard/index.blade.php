@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php use App\Support\Duration; @endphp
<div class="page-head">
    <div><h1>Dashboard</h1><p>SLA performance in working time. {{ $ranges[$range] }}.</p></div>
    <form method="get" class="actions">
        @foreach($ranges as $key => $label)
            <a class="btn {{ (string) $key === $range ? '' : 'secondary' }} small" href="{{ route('dashboard', ['range' => $key]) }}">{{ $label }}</a>
        @endforeach
    </form>
</div>

<div class="grid cols-4">
    <div class="card stat"><div class="label">Open tickets</div><div class="value">{{ $overview['open'] }}</div><div class="sub">{{ $overview['unassigned'] }} unassigned · {{ $overview['resolved'] }} resolved</div></div>
    <div class="card stat"><div class="label">Breach rate</div><div class="value {{ $overview['breach_rate'] > 25 ? 'danger' : '' }}">{{ $overview['breach_rate'] }}%</div><div class="sub">{{ $overview['breached'] }} of {{ $overview['total'] }} tickets missed a target</div></div>
    <div class="card stat"><div class="label">Average first response</div><div class="value">{{ Duration::short($overview['avg_response']) }}</div><div class="sub">working time</div></div>
    <div class="card stat"><div class="label">Average resolution</div><div class="value">{{ Duration::short($overview['avg_resolution']) }}</div><div class="sub">working time, resolved tickets</div></div>
</div>

<div class="card flush" style="margin-top:16px">
    <div class="card-head" style="padding:22px 24px 0"><h2>Needs attention</h2><span class="muted small">{{ $overview['at_risk'] }} at risk right now</span></div>
    @if($attention->isEmpty())
        <div class="empty">Nothing is at risk or breached.</div>
    @else
    <table><thead><tr><th>Ticket</th><th>Priority</th><th>Assignee</th><th>Response</th><th>Resolution</th></tr></thead><tbody>
    @foreach($attention as $ticket)
        <tr>
            <td><a href="{{ route('tickets.show', $ticket) }}"><strong>{{ $ticket->number }}</strong> {{ $ticket->subject }}</a></td>
            <td>@include('partials.priority-badge', ['priority' => $ticket->priority])</td>
            <td>{{ $ticket->assignee?->name ?? 'Unassigned' }}</td>
            <td>@include('partials.sla-clock', ['ticket' => $ticket, 'which' => 'response'])</td>
            <td>@include('partials.sla-clock', ['ticket' => $ticket, 'which' => 'resolution'])</td>
        </tr>
    @endforeach
    </tbody></table>
    @endif
</div>

<div class="card flush" style="margin-top:16px">
    <div class="card-head" style="padding:22px 24px 0"><h2>Per agent</h2></div>
    <table><thead><tr><th>Agent</th><th class="num">Assigned</th><th class="num">Open</th><th class="num">Resolved</th><th class="num">Breached</th><th class="num">Breach rate</th><th class="num">Avg response</th><th class="num">Avg resolution</th></tr></thead><tbody>
    @foreach($agents as $row)
        <tr>
            <td>{{ $row['agent']->name }} <span class="badge mist">{{ $row['agent']->role }}</span></td>
            <td class="num">{{ $row['total'] }}</td><td class="num">{{ $row['open'] }}</td><td class="num">{{ $row['resolved'] }}</td>
            <td class="num">{{ $row['breached'] }}</td><td class="num">{{ $row['total'] ? $row['breach_rate'].'%' : '-' }}</td>
            <td class="num">{{ Duration::short($row['avg_response']) }}</td><td class="num">{{ Duration::short($row['avg_resolution']) }}</td>
        </tr>
    @endforeach
    </tbody></table>
</div>
@endsection
