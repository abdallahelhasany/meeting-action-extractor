<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Meeting Action Extractor') | Abdallah Elhasany</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Spectral:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite('resources/css/app.css')
</head>
<body>
    <header class="header">
        <div class="header-inner">
            <div class="brand">
                <a href="{{ auth()->check() ? route('meetings.index') : route('login') }}">Abdallah Elhasany</a>
                <span>Meeting Action Extractor</span>
            </div>
            <nav class="nav">
                @auth
                    <a href="{{ route('meetings.index') }}">Meetings</a>
                    <a href="{{ route('meetings.create') }}">New transcript</a>
                    <span class="who">{{ auth()->user()->name }}</span>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-quiet btn-sm" type="submit">Sign out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}">Sign in</a>
                    <a href="{{ route('register') }}">Create account</a>
                @endauth
            </nav>
        </div>
    </header>

    <main>
        <div class="container">
            @if (session('status'))
                <div class="flash flash-ok" role="status">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="flash flash-error" role="alert">{{ session('error') }}</div>
            @endif
            @yield('content')
        </div>
    </main>

    <footer class="footer">Abdallah Elhasany | عبدالله الحسني</footer>
<script>
document.querySelectorAll('table').forEach(function (t) {
    var heads = Array.prototype.map.call(t.querySelectorAll('thead th'), function (h) { return h.textContent.trim(); });
    t.querySelectorAll('tbody tr').forEach(function (tr) {
        Array.prototype.forEach.call(tr.children, function (td, i) {
            if (td.tagName === 'TD' && heads[i] && td.colSpan < 2) { td.setAttribute('data-label', heads[i]); }
        });
    });
});
</script>
</body>
</html>
