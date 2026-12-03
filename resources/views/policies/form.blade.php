@extends('layouts.app')
@section('title', $policy->exists ? 'Edit policy' : 'New policy')
@section('content')
@php
    $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $days = old('business_days', $policy->business_days ?? []);
    $defaults = ['urgent' => [60, 240], 'high' => [120, 480], 'normal' => [240, 960], 'low' => [480, 2400]];
@endphp
<div class="page-head"><div><h1>{{ $policy->exists ? 'Edit '.$policy->name : 'New SLA policy' }}</h1><p>Targets are in working minutes inside the daily window.</p></div></div>
<form method="post" action="{{ $policy->exists ? route('policies.update', $policy) : route('policies.store') }}">
    @csrf @if($policy->exists) @method('PUT') @endif
    <div class="card">
        <div class="field"><label for="name">Name</label><input id="name" type="text" name="name" value="{{ old('name', $policy->name) }}" required>@error('name')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label>Working days</label>
            <div class="checks">@foreach($dayNames as $n => $label)<label><input type="checkbox" name="business_days[]" value="{{ $n }}" @checked(in_array($n, array_map('intval', $days)))> {{ $label }}</label>@endforeach</div>
            @error('business_days')<div class="error">{{ $message }}</div>@enderror @error('business_days.*')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="hours-grid">
            <div class="field"><label for="day_start">Day starts</label><input id="day_start" type="text" name="day_start" value="{{ old('day_start', $policy->day_start) }}" placeholder="09:00">@error('day_start')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="day_end">Day ends</label><input id="day_end" type="text" name="day_end" value="{{ old('day_end', $policy->day_end) }}" placeholder="17:00">@error('day_end')<div class="error">{{ $message }}</div>@enderror</div>
            <div class="field"><label for="timezone">Timezone</label><input id="timezone" type="text" name="timezone" value="{{ old('timezone', $policy->timezone) }}" placeholder="Africa/Cairo">@error('timezone')<div class="error">{{ $message }}</div>@enderror</div>
        </div>
        <div class="hours-grid">
            <div class="field"><label for="warning_percent">Warn at (% of target used)</label><input id="warning_percent" type="number" name="warning_percent" min="1" max="99" value="{{ old('warning_percent', $policy->warning_percent) }}">@error('warning_percent')<div class="error">{{ $message }}</div>@enderror</div>
        </div>
        <label style="font-weight:400;display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="is_default" value="1" @checked(old('is_default', $policy->is_default))> Use as the default policy for new tickets</label>
    </div>
    <div class="card flush" style="margin-top:16px">
        <table class="targets"><thead><tr><th>Priority</th><th>First response (minutes)</th><th>Resolution (minutes)</th></tr></thead><tbody>
        @foreach(\App\Models\SlaPolicy::PRIORITIES as $p)
            @php $t = $targets[$p] ?? null; @endphp
            <tr><td>{{ ucfirst($p) }}</td>
                <td><input type="number" min="1" name="targets[{{ $p }}][response_minutes]" value="{{ old("targets.$p.response_minutes", $t->response_minutes ?? $defaults[$p][0]) }}">@error("targets.$p.response_minutes")<div class="error">{{ $message }}</div>@enderror</td>
                <td><input type="number" min="1" name="targets[{{ $p }}][resolution_minutes]" value="{{ old("targets.$p.resolution_minutes", $t->resolution_minutes ?? $defaults[$p][1]) }}">@error("targets.$p.resolution_minutes")<div class="error">{{ $message }}</div>@enderror</td></tr>
        @endforeach
        </tbody></table>
    </div>
    <div class="actions" style="margin-top:16px"><button class="btn" type="submit">Save policy</button><a class="btn quiet" href="{{ route('policies.index') }}">Cancel</a></div>
</form>
@endsection
