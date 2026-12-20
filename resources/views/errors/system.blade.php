<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'System Notice' }} — {{ $siteTitle ?? 'Enterprise HRMS' }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 560px; width: 100%; background: #ffffff; border-radius: 14px; padding: 32px; box-shadow: 0 12px 35px rgba(15,23,42,.12); border-top: 6px solid {{ $sidebarColor ?? '#7d1c2f' }}; }
        .code { font-size: 12px; font-weight: 700; color: {{ $primaryColor ?? '#0284c7' }}; text-transform: uppercase; letter-spacing: .08em; }
        h1 { margin: 8px 0 10px; font-size: 22px; }
        p { margin: 0 0 16px; color: #475569; line-height: 1.6; font-size: 14px; }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; }
        a.btn { text-decoration: none; background: {{ $primaryColor ?? '#0284c7' }}; color: #fff; font-size: 13px; font-weight: 600; padding: 10px 16px; border-radius: 8px; }
        a.btn-sec { text-decoration: none; background: #e2e8f0; color: #0f172a; font-size: 13px; font-weight: 600; padding: 10px 16px; border-radius: 8px; }
    </style>
</head>
<body>
    <div class="card">
        <div class="code">Status {{ $status ?? 500 }}</div>
        <h1>{{ $title ?? 'Unable to Complete Request' }}</h1>
        <p>{{ $message ?? 'A system error occurred. Please contact your administrator if this persists.' }}</p>
        <div class="actions">
            <a class="btn" href="/dashboard">Go to Dashboard</a>
            <a class="btn-sec" href="/login">Login Page</a>
        </div>
    </div>
</body>
</html>
