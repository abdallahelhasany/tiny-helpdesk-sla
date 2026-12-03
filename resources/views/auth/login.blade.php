@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="auth card">
    <h1>Sign in</h1>
    <p class="muted">Use your helpdesk account.</p>
    <form method="post" action="{{ route('login.store') }}" style="margin-top:20px">
        @csrf
        <div class="field"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>@error('email')<div class="error">{{ $message }}</div>@enderror</div>
        <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" required>@error('password')<div class="error">{{ $message }}</div>@enderror</div>
        <button class="btn" type="submit">Sign in</button>
    </form>
    <div class="demo">Demo accounts (after <code>php artisan db:seed</code>): <code>admin@helpdesk.test</code>, <code>nour@helpdesk.test</code> (agent), <code>mona@customer.test</code> (customer). The password is set by <code>HELPDESK_DEMO_PASSWORD</code>, see the README.</div>
</div>
@endsection
