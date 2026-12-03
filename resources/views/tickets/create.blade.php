@extends('layouts.app')
@section('title', 'New ticket')
@section('content')
<div class="page-head"><div><h1>New ticket</h1><p>The SLA clocks start as soon as the ticket is opened.</p></div></div>
<div class="card" style="max-width:720px">
<form method="post" action="{{ route('tickets.store') }}">
    @csrf
    @if(auth()->user()->isStaff())
        <div class="field"><label for="requester_id">Customer</label>
            <select id="requester_id" name="requester_id" required><option value="">Choose a customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected(old('requester_id') == $c->id)>{{ $c->name }} ({{ $c->email }})</option>@endforeach</select>
            @error('requester_id')<div class="error">{{ $message }}</div>@enderror</div>
    @endif
    <div class="field"><label for="subject">Subject</label><input id="subject" type="text" name="subject" value="{{ old('subject') }}" maxlength="200" required>@error('subject')<div class="error">{{ $message }}</div>@enderror</div>
    <div class="field"><label for="priority">Priority</label>
        <select id="priority" name="priority">@foreach(\App\Models\SlaPolicy::PRIORITIES as $p)<option value="{{ $p }}" @selected(old('priority', 'normal') === $p)>{{ ucfirst($p) }}</option>@endforeach</select>
        @error('priority')<div class="error">{{ $message }}</div>@enderror</div>
    <div class="field"><label for="body">Describe the problem</label><textarea id="body" name="body" required>{{ old('body') }}</textarea>@error('body')<div class="error">{{ $message }}</div>@enderror</div>
    <div class="actions"><button class="btn" type="submit">Open ticket</button><a class="btn quiet" href="{{ route('tickets.index') }}">Cancel</a></div>
</form>
</div>
@endsection
