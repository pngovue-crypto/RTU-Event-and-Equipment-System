<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>RTU password reset code</title>
</head>
<body style="margin:0;padding:24px;background:#f2f5fa;font-family:Arial,Helvetica,sans-serif;color:#24364b">
    <div style="display:none!important;visibility:hidden;opacity:0;color:transparent;height:0;width:0;max-height:0;max-width:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px">
        Your 4-digit RTU password reset code: {{ $code }}. Copy this code to continue.
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden">
        <tr>
            <td style="padding:28px 32px 18px;text-align:center;background:#174782">
                <img src="{{ $message->embed(public_path('images/rtu-logo.png')) }}" alt="Rizal Technological University seal" width="76" height="76" style="display:block;width:76px;height:76px;margin:0 auto 12px;border:0;border-radius:50%;background:#fff">
                <div style="font-size:18px;font-weight:700;color:#fff">Rizal Technological University</div>
                <div style="margin-top:5px;font-size:12px;color:#dce9fb">EVENTORA Account Security</div>
            </td>
        </tr>
        <tr>
            <td style="padding:30px 32px">
                <p style="margin:0 0 12px;font-size:16px">Hello {{ $name }},</p>
                <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#53647b">Copy this 4-digit code and paste it into the verification boxes to reset your EVENTORA account password:</p>
                <div style="padding:18px;text-align:center;border-radius:10px;background:#f2f6fd;color:#174782">
                    <code style="font-family:Arial,Helvetica,sans-serif;font-size:34px;font-weight:700;letter-spacing:8px;user-select:all">{{ $code }}</code>
                </div>
                <p style="margin:20px 0 0;font-size:13px;line-height:1.6;color:#53647b">This code expires in {{ $expiresInMinutes }} minutes and can only be used once. If you did not request a password reset, you can ignore this message.</p>
                <p style="margin:24px 0 0;font-size:12px;color:#78879a">Rizal Technological University · MISO</p>
            </td>
        </tr>
    </table>
</body>
</html>
