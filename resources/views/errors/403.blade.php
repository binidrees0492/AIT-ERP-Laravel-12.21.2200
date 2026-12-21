<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 Access Restricted — {{ config('app.name', 'AIT ERP v.12.19.1500') }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            background: #f8fafc;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 560px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }
        .bar {
            height: 6px;
            background: linear-gradient(90deg, #f43f5e, #f59e0b, #4f46e5);
        }
        .body {
            padding: 40px 32px;
            text-align: center;
        }
        .icon-wrap {
            width: 72px;
            height: 72px;
            margin: 0 auto 20px;
            border-radius: 18px;
            background: #fff1f2;
            border: 1px solid #fecdd3;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #e11d48;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 9999px;
            background: #fff1f2;
            color: #be123c;
            border: 1px solid #fecdd3;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 12px;
        }
        h1 { font-size: 26px; font-weight: 800; margin-bottom: 10px; color: #0f172a; }
        p { font-size: 14px; color: #475569; line-height: 1.6; margin-bottom: 24px; }
        .actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary { background: #4f46e5; color: #ffffff; }
        .btn-primary:hover { background: #4338ca; }
        .btn-secondary { background: #ffffff; color: #334155; border-color: #cbd5e1; }
        .btn-secondary:hover { background: #f1f5f9; }
    </style>
</head>
<body>
    <div class="card">
        <div class="bar"></div>
        <div class="body">
            <div class="icon-wrap">
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    <rect x="9" y="11" width="6" height="5" rx="1"/>
                    <path d="M10 11V9a2 2 0 1 1 4 0v2"/>
                </svg>
            </div>
            <div class="badge">HTTP 403 &bull; Access Restricted</div>
            <h1>Clearance Required</h1>
            <p>{{ $exception->getMessage() ?: 'You do not have permission to access this module or resource. Please contact your administrator.' }}</p>
            <div class="actions">
                <a href="{{ url('/dashboard') }}" class="btn btn-primary">Return to Dashboard</a>
                <button type="button" onclick="history.back()" class="btn btn-secondary">Go Back</button>
            </div>
        </div>
    </div>
</body>
</html>
