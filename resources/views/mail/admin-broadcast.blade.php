<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $subjectLine }}</title>
    </head>
    <body style="margin:0;padding:32px 20px;background:#f7f7f8;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#121212;">
        <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:24px;padding:32px;box-shadow:0 10px 30px rgba(20,20,40,.08);">
            @php($logoSrc = isset($message) ? $message->embed(public_path('logo/email-logo.png')) : asset('logo/email-logo.png'))

            <img
                src="{{ $logoSrc }}"
                width="48"
                height="48"
                alt="{{ config('app.name') }}"
                style="display:block;width:48px;height:48px;margin:0 0 16px;border:0;outline:none;text-decoration:none;"
            >

            <h1 style="margin:0 0 20px;font-size:24px;line-height:1.3;">{{ $subjectLine }}</h1>

            <div style="font-size:15px;line-height:1.7;color:#3c3c42;">
                {!! nl2br(e($bodyText)) !!}
            </div>

            <p style="margin:28px 0 0;padding-top:20px;border-top:1px solid #ececf0;font-size:13px;line-height:1.6;color:#5f5f66;">
                You are receiving this because you have a {{ config('app.name') }} account.
                Reply to this email or contact
                <a href="mailto:{{ config('mail.reply_to.address') }}" style="color:#3b2f8f;">{{ config('mail.reply_to.address') }}</a>.
            </p>
        </div>
    </body>
</html>
