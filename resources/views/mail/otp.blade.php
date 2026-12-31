<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name') }} verification code</title>
    </head>
    <body style="margin:0;padding:32px 20px;background:#f7f7f8;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#121212;">
        <div style="max-width:440px;margin:0 auto;background:#ffffff;border-radius:24px;padding:32px;box-shadow:0 10px 30px rgba(20,20,40,.08);">
            @php($logoSrc = isset($message) ? $message->embed(public_path('logo/email-logo.png')) : asset('logo/email-logo.png'))

            <img
                src="{{ $logoSrc }}"
                width="48"
                height="48"
                alt="{{ config('app.name') }}"
                style="display:block;width:48px;height:48px;margin:0 0 16px;border-radius:14px;border:0;outline:none;text-decoration:none;"
            >

            <p style="margin:0;font-size:14px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:#5f5f66;">
                {{ config('app.name') }}
            </p>

            <h1 style="margin:16px 0 8px;font-size:24px;line-height:1.25;">Your verification code</h1>

            <p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#5f5f66;">
                Enter this six-digit code to verify your email address. It expires in 10 minutes.
            </p>

            <p style="margin:0;padding:18px 24px;border-radius:16px;background:#f0f0f2;text-align:center;font-size:32px;font-weight:700;letter-spacing:.32em;">
                {{ $code }}
            </p>

            <p style="margin:24px 0 0;font-size:13px;line-height:1.6;color:#5f5f66;">
                If you did not create a {{ config('app.name') }} account, you can ignore this email.
            </p>
        </div>
    </body>
</html>
