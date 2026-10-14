<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Connecting to Wi-Fi</title>
    <style>body{font:18px system-ui;max-width:32rem;margin:15vh auto;padding:24px;color:#172033}button{padding:14px 24px;font:inherit;cursor:pointer}</style>
</head>
<body>
    <h1>Connecting to Wi-Fi…</h1>
    <p>Your access is ready. Keep this page open while we connect you.</p>
    <form id="hotspot-login" action="{{ config('hotspot.login_url') }}" method="post">
        <input type="hidden" name="username" value="{{ $username }}">
        <input type="hidden" name="password" value="{{ $responsePassword }}">
        <input type="hidden" name="dst" value="{{ config('hotspot.status_url') }}">
        <input type="hidden" name="popup" value="false">
        <button type="submit">Connect now</button>
    </form>
    <script>document.getElementById('hotspot-login').submit();</script>
</body>
</html>
