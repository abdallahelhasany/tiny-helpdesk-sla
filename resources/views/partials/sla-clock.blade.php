@php
    $snap = $clock->snapshot($ticket, $which, now());
    $state = $snap['state'];
    $tz = $ticket->policy->timezone;
    $cls = $state;
    $label = match (true) {
        $state === 'met' => 'Met in '.\App\Support\Duration::short($snap['elapsed']),
        $state === 'missed' => 'Missed, took '.\App\Support\Duration::short($snap['elapsed']),
        $state === 'breached' => 'Overdue by '.\App\Support\Duration::short(max(0, $snap['elapsed'] - $snap['target'])),
        default => \App\Support\Duration::short($snap['remaining']).' left',
    };
    $stateLabel = ['ok' => 'On track', 'warning' => 'At risk', 'breached' => 'Breached', 'met' => 'Met', 'missed' => 'Missed'][$state];
@endphp
<span class="clock {{ $cls }}" data-state="{{ $state }}">
    <span class="top"><span>{{ $which === 'response' ? 'Response' : 'Resolution' }}</span><span>{{ $stateLabel }} · {{ min(999, (int) round($snap['percent'])) }}%</span></span>
    <span class="txt">{{ $label }}</span>
    <span class="bar"><span style="width: {{ min(100, $snap['percent']) }}%"></span></span>
    @if($snap['running'] && $snap['due_at'])
        <span class="top" style="margin-top:4px"><span>{{ $snap['due_at']->setTimezone($tz)->format('D j M, H:i') }}</span><span data-live-due="{{ $snap['due_at']->getTimestamp() }}"></span></span>
    @endif
</span>
