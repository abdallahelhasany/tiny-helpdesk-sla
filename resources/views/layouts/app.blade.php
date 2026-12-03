<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Tiny Helpdesk') | Abdallah Elhasany</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="header">
    <div class="header-inner">
        <a class="brand" href="{{ url('/') }}"><span class="wordmark">Abdallah Elhasany</span><span class="product">Tiny Helpdesk</span></a>
        @auth
            <nav class="nav">
                @if(auth()->user()->isStaff())
                    <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Dashboard</a>
                @endif
                <a href="{{ route('tickets.index') }}" @class(['active' => request()->routeIs('tickets.*')])>Tickets</a>
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('policies.index') }}" @class(['active' => request()->routeIs('policies.*')])>SLA policies</a>
                @endif
            </nav>
            <div class="userbox">
                <span>{{ auth()->user()->name }} <span class="badge mist">{{ auth()->user()->role }}</span></span>
                <form method="post" action="{{ route('logout') }}" class="inline">@csrf<button class="btn quiet small" type="submit">Sign out</button></form>
            </div>
        @endauth
    </div>
</header>
<main class="main">
    @if(session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if($errors->has('ticket'))<div class="alert danger">{{ $errors->first('ticket') }}</div>@endif
    @yield('content')
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
<script src="{{ asset('js/live.js') }}" defer></script>
</body>
</html>
