@extends('layouts.app')
@section('title', $ticket->number)
@section('content')
@php $staff = auth()->user()->isStaff(); $tz = $ticket->policy->timezone; @endphp
<div class="page-head">
    <div>
        <h1>{{ $ticket->number }} · {{ $ticket->subject }}</h1>
        <p><span class="badge {{ $ticket->isOpen() ? 'brand' : 'ok' }}">{{ ucfirst($ticket->status) }}</span> @include('partials.priority-badge', ['priority' => $ticket->priority]) <span class="muted">opened {{ $ticket->created_at->setTimezone($tz)->format('D j M Y, H:i') }} by {{ $ticket->requester->name }}</span></p>
    </div>
    <div class="actions">
        @if($staff && $ticket->isOpen())<form class="inline" method="post" action="{{ route('tickets.resolve', $ticket) }}">@csrf<button class="btn" type="submit">Resolve</button></form>@endif
        @if($staff && ! $ticket->isOpen())<form class="inline" method="post" action="{{ route('tickets.reopen', $ticket) }}">@csrf<button class="btn secondary" type="submit">Reopen</button></form>@endif
        <a class="btn quiet" href="{{ route('tickets.index') }}">All tickets</a>
    </div>
</div>

<div class="split">
    <div>
        <div class="thread">
            @foreach($replies as $r)
                <div class="msg {{ $r->is_internal ? 'internal' : ($r->author->isStaff() ? 'staff' : '') }}">
                    <div class="who"><span>{{ $r->author->name }} @if($r->is_internal)<span class="badge warn">Internal note</span>@elseif($r->author->isStaff())<span class="badge brand">Agent</span>@endif</span><span class="muted small">{{ $r->created_at->setTimezone($tz)->format('D j M, H:i') }}</span></div>
                    <div class="body">{{ $r->body }}</div>
                </div>
            @endforeach
        </div>

        <div class="card" style="margin-top:16px">
            <h2 style="margin-bottom:14px">{{ $ticket->isOpen() ? 'Reply' : ($staff ? 'Add a reply' : 'Reply to reopen this ticket') }}</h2>
            <form method="post" action="{{ route('tickets.reply', $ticket) }}">
                @csrf
                <div class="field"><textarea name="body" required aria-label="Message">{{ old('body') }}</textarea>@error('body')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="actions">
                    <button class="btn" type="submit">Send reply</button>
                    @if($staff)<label style="margin:0;font-weight:400;display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="internal" value="1"> Internal note, hidden from the customer</label>@endif
                </div>
                @if(! $staff && ! $ticket->isOpen())<p class="hint">Replying will reopen the ticket.</p>@endif
            </form>
        </div>

        @if($staff)
        <div class="card">
            <h2 style="margin-bottom:8px">Timeline</h2>
            <ul class="timeline">
                @foreach($events as $e)
                    <li><strong>{{ str_replace('_', ' ', ucfirst($e->type)) }}</strong>@if($e->actor) <span class="muted">by {{ $e->actor->name }}</span>@endif @if($e->detail)<div>{{ $e->detail }}</div>@endif<div class="when">{{ $e->created_at->setTimezone($tz)->format('D j M Y, H:i') }}</div></li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>

    <div>
        @if($staff)
        <div class="clock-row">
            <div class="clock-box"><div class="name"><span>First response</span><span class="muted small">target {{ \App\Support\Duration::short($ticket->response_target_minutes * 60) }}</span></div>@include('partials.sla-clock', ['ticket' => $ticket, 'which' => 'response'])</div>
            <div class="clock-box"><div class="name"><span>Resolution</span><span class="muted small">target {{ \App\Support\Duration::short($ticket->resolution_target_minutes * 60) }}</span></div>@include('partials.sla-clock', ['ticket' => $ticket, 'which' => 'resolution'])</div>
        </div>
        <p class="hint" style="margin:8px 4px 16px">Working time under "{{ $ticket->policy->name }}": {{ $ticket->policy->day_start }} to {{ $ticket->policy->day_end }}, {{ $tz }}. Warning at {{ $ticket->policy->warning_percent }}%.</p>
        @endif

        <div class="card">
            <h2 style="margin-bottom:14px">Details</h2>
            <dl class="kv">
                <dt>Customer</dt><dd>{{ $ticket->requester->name }}<div class="muted small">{{ $ticket->requester->email }}</div></dd>
                <dt>Assignee</dt><dd>{{ $ticket->assignee?->name ?? 'Unassigned' }}</dd>
                <dt>First reply</dt><dd>{{ $ticket->first_response_at ? $ticket->first_response_at->setTimezone($tz)->format('D j M, H:i') : 'Not yet' }}</dd>
                <dt>Resolved</dt><dd>{{ $ticket->resolved_at ? $ticket->resolved_at->setTimezone($tz)->format('D j M, H:i') : '-' }}</dd>
            </dl>
        </div>

        @if($staff)
        <div class="card">
            <h2 style="margin-bottom:14px">Manage</h2>
            <form method="post" action="{{ route('tickets.assign', $ticket) }}" class="field">
                @csrf<label for="assignee_id">Assignee</label>
                <div class="actions"><select id="assignee_id" name="assignee_id" style="flex:1"><option value="">Unassigned</option>@foreach($agents as $a)<option value="{{ $a->id }}" @selected($ticket->assignee_id === $a->id)>{{ $a->name }}</option>@endforeach</select><button class="btn secondary small" type="submit">Assign</button></div>
                @error('assignee_id')<div class="error">{{ $message }}</div>@enderror
            </form>
            <form method="post" action="{{ route('tickets.priority', $ticket) }}">
                @csrf<label for="priority">Priority</label>
                <div class="actions"><select id="priority" name="priority" style="flex:1">@foreach(\App\Models\SlaPolicy::PRIORITIES as $p)<option value="{{ $p }}" @selected($ticket->priority === $p)>{{ ucfirst($p) }}</option>@endforeach</select><button class="btn secondary small" type="submit">Change</button></div>
                @error('priority')<div class="error">{{ $message }}</div>@enderror
            </form>
        </div>
        @endif
    </div>
</div>
@endsection
