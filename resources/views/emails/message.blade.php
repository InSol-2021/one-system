<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject }}</title>
</head>
<body style="margin: 0; background: #f3f4f6; font-family: Arial, sans-serif; line-height: 1.6; color: #1f2937;">
    <div style="max-width: 560px; margin: 0 auto; padding: 24px;">
        <div style="background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 32px;">
            <h1 style="margin: 0 0 16px; font-size: 20px;">{{ $subject }}</h1>
            <p>Hello {{ $name }},</p>
            @foreach ($lines as $line)
                <p>{{ $line }}</p>
            @endforeach
            @if ($url)
                <p style="margin: 24px 0;">
                    <a href="{{ $url }}" style="display: inline-block; background: #1e40af; color: #ffffff; padding: 12px 24px; border-radius: 6px; text-decoration: none;">{{ $button }}</a>
                </p>
                <p style="font-size: 13px; color: #6b7280;">If the button does not work, copy this address into your browser:<br><span style="word-break: break-all;">{{ $url }}</span></p>
            @endif
        </div>
        <p style="text-align: center; font-size: 13px; color: #6b7280;">Sent by {{ config('app.name') }}. Questions? Contact your administrator.</p>
    </div>
</body>
</html>
