<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>System Maintenance · EVENTORA</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body class="maintenance-page">
    <main>
        <p class="maintenance-eyebrow">EVENTORA · SYSTEM NOTICE</p>
        <h1>We’ll be back shortly</h1>
        <p>{{ $announcement }}</p>
        <span>HTTP 503 · Scheduled maintenance</span>
    </main>
</body>
</html>
