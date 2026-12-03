@extends('layouts.app')
@section('title', 'SLA policies')
@section('content')
@php $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun']; @endphp
<div class="page-head"><div><h1>SLA policies</h1><p>Working hours and targets. New tickets use the default policy.</p></div><a class="btn" href="{{ route('policies.create') }}">New policy</a></div>
@foreach($policies as $policy)
<div class="card">
    <div class="card-head"><div><h2>{{ $policy->name }} @if($policy->is_default)<span class="badge ok">Default</span>@endif</h2>
        <div class="muted small">{{ implode(', ', array_map(fn ($d) => $dayNames[$d], collect($policy->business_days)->sort()->values()->all())) }} · {{ $policy->day_start }} to {{ $policy->day_end }} · {{ $policy->timezone }} · warning at {{ $policy->warning_percent }}% · {{ $policy->tickets_count }} tickets</div></div>
        <a class="btn secondary small" href="{{ route('policies.edit', $policy) }}">Edit</a></div>
    <table class="targets"><thead><tr><th>Priority</th><th class="num">First response</th><th class="num">Resolution</th></tr></thead><tbody>
    @foreach(\App\Models\SlaPolicy::PRIORITIES as $p)
        @php $t = $policy->targets->firstWhere('priority', $p); @endphp
        <tr><td>{{ ucfirst($p) }}</td><td class="num">{{ $t ? \App\Support\Duration::short($t->response_minutes * 60) : '-' }}</td><td class="num">{{ $t ? \App\Support\Duration::short($t->resolution_minutes * 60) : '-' }}</td></tr>
    @endforeach
    </tbody></table>
</div>
@endforeach
@endsection
