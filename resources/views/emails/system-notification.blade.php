<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $notification->title }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1f2937; line-height: 1.5; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px;">
        <div style="font-size: 12px; text-transform: uppercase; letter-spacing: 0.05em; color: #6b7280; margin-bottom: 8px;">
            StockMate · {{ ucfirst($notification->category ?? 'system') }} · {{ strtoupper($notification->priority ?? 'normal') }}
        </div>
        <h2 style="margin: 0 0 12px; font-size: 18px; color: #111827;">{{ $notification->title }}</h2>
        <p style="margin: 0 0 16px; color: #374151;">{{ $notification->message }}</p>
        @if(!empty($notification->action_url))
            <a href="{{ url($notification->action_url) }}" style="display: inline-block; background: #ea580c; color: #ffffff; text-decoration: none; padding: 10px 16px; border-radius: 6px; font-weight: 600; font-size: 14px;">
                View Details
            </a>
        @endif
    </div>
</body>
</html>
