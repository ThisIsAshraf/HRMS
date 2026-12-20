<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Maintenance' }} — {{ $siteTitle ?? 'Enterprise HRMS' }}</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #f8fafc; display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; }
        .card { max-width: 540px; width: 100%; background: #ffffff; color: #0f172a; border-radius: 14px; padding: 32px; box-shadow: 0 20px 50px rgba(0,0,0,.35); border-top: 6px solid {{ $sidebarColor ?? '#7d1c2f' }}; }
        .badge { display: inline-block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; padding: 4px 10px; border-radius: 999px; background: #fef3c7; color: #92400e; }
        h1 { margin: 14px 0 8px; font-size: 24px; }
        p { margin: 0 0 14px; color: #475569; line-height: 1.6; font-size: 14px; }
        .meta { font-size: 12px; color: #64748b; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; margin-bottom: 18px; }
        a.btn { display: inline-block; text-decoration: none; background: {{ $primaryColor ?? '#0284c7' }}; color: #fff; font-size: 13px; font-weight: 600; padding: 10px 16px; border-radius: 8px; }
    </style>
</head>
<body>
    <div class="card">
        <span class="badge">Maintenance Window</span>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        @if(!empty($eta))
            <div class="meta"><strong>Estimated Return:</strong> {{ $eta }}</div>
        @endif
        <a class="btn" href="/login">Admin Sign In</a>
    </div>
</body>
</html>
