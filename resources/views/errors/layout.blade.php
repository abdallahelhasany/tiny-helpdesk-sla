<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Abdallah Elhasany</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="header"><div class="header-inner"><a class="brand" href="{{ url('/') }}"><span class="wordmark">Abdallah Elhasany</span><span class="product">Tiny Helpdesk</span></a></div></header>
<main class="main">
    <div class="err-page card">
        <div class="code">@yield('code')</div>
        <h1 style="margin-top:12px">@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="btn" href="{{ url('/') }}">Back to the helpdesk</a>
    </div>
</main>
<footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
</body>
</html>
