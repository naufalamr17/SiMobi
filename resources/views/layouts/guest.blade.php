<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
<title>SiMobi · Staff access</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="guest-shell">
<div class="guest-workspace">
    <header class="guest-header">
        <a class="brand" href="{{ route('login') }}"><b>✈︎</b><span>SiMobi</span></a>
        <span class="guest-access-tag">Staff access</span>
    </header>
    <main class="guest-main">
        <section class="guest-intro">
            <div class="kicker">Corporate travel</div>
            <h1>Your travel desk, all in one place.</h1>
            <p>Sign in to manage company travel, requests, and the people behind every journey.</p>
        </section>
        <div class="guest-card">{{ $slot }}</div>
    </main>
    <footer class="guest-footer">MLP <span aria-hidden="true">·</span> EMAS</footer>
</div>
</body></html>
