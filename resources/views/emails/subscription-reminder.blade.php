<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $subject ?? 'Subscription Reminder' }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; background-color: #f9fafb; padding: 24px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px;">
        <h2 style="margin-top: 0; color: #111827;">{{ $headline ?? 'Subscription Notice' }}</h2>

        <p>Hello {{ $owner_name ?? 'Account Owner' }},</p>

        @foreach ($body_lines ?? [] as $line)
            <p>{{ $line }}</p>
        @endforeach

        <ul style="padding-left: 18px; color: #374151;">
            @if (!empty($plan_name))
                <li><strong>Plan:</strong> {{ $plan_name }}</li>
            @endif
            @if (!empty($expires_at))
                <li><strong>Expiration Date:</strong> {{ $expires_at }}</li>
            @endif
            @if (!empty($grace_ends_at))
                <li><strong>Grace Period Ends:</strong> {{ $grace_ends_at }}</li>
            @endif
        </ul>

        <p style="margin: 24px 0;">
            <a href="{{ $portal_url ?? config('app.url') }}"
               style="display: inline-block; background-color: #2563eb; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-weight: bold;">
                Manage Subscription
            </a>
        </p>

        <p style="color: #6b7280; font-size: 13px; margin-bottom: 0;">
            Thank you,<br>{{ config('app.name') }}
        </p>
    </div>
</body>
</html>
