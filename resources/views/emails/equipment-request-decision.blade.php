<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>EVENTORA Equipment Request Update</title>
</head>
<body style="margin:0;padding:24px;background:#f2f5fa;font-family:Arial,Helvetica,sans-serif;color:#24364b">
    <div style="display:none!important;visibility:hidden;opacity:0;color:transparent;height:0;width:0;max-height:0;max-width:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px">
        Your EVENTORA equipment request {{ $reference }} is {{ strtolower($statusLabel) }}.
    </div>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden">
        <tr>
            <td style="padding:26px 30px 22px;text-align:center;background:#174782;border-bottom:5px solid #f5c542">
                <img src="{{ $message->embed(public_path('images/rtu-logo.png')) }}" alt="Rizal Technological University seal" width="68" height="68" style="display:block;width:68px;height:68px;margin:0 auto 10px;border:0;border-radius:50%;background:#fff">
                <div style="font-size:18px;font-weight:700;color:#fff">Rizal Technological University</div>
                <div style="margin-top:5px;font-size:12px;color:#dce9fb">EVENTORA · MISO</div>
            </td>
        </tr>
        <tr>
            <td style="padding:30px">
                <p style="margin:0 0 16px;font-size:16px">Hello {{ $recipientName }},</p>
                <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#53647b">{{ $customMessage }}</p>
                <div style="margin:0 0 20px;padding:18px 20px;border:1px solid {{ $approved ? '#b7e2c7' : '#f1b9bd' }};border-radius:11px;background:{{ $approved ? '#f0faf3' : '#fff3f3' }}">
                    <span style="display:inline-block;margin-bottom:12px;padding:6px 10px;border-radius:999px;background:{{ $approved ? '#d9f2e2' : '#fde1e2' }};color:{{ $approved ? '#17643b' : '#a52e38' }};font-size:12px;font-weight:700;letter-spacing:.7px">{{ $statusLabel }}</span>
                    <div style="font-size:12px;color:#708198">Request {{ $reference }}</div>
                    <div style="margin-top:5px;font-size:20px;line-height:1.35;font-weight:700;color:#1b2b44">{{ $equipmentName }}</div>
                </div>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:13px;line-height:1.6">
                    <tr><td style="padding:6px 0;color:#71829e;width:130px">Department</td><td style="padding:6px 0;color:#24364b;font-weight:600">{{ $department }}</td></tr>
                    <tr><td style="padding:6px 0;color:#71829e">Quantity</td><td style="padding:6px 0;color:#24364b;font-weight:600">{{ $quantity }}</td></tr>
                    <tr><td style="padding:6px 0;color:#71829e">Requested pickup</td><td style="padding:6px 0;color:#24364b;font-weight:600">{{ $startsAt }}</td></tr>
                    @if ($lateApproval)<tr><td style="padding:6px 0;color:#71829e">Collect by</td><td style="padding:6px 0;color:#24364b;font-weight:600">{{ $pickupDeadlineAt }}</td></tr>@endif
                    <tr><td style="padding:6px 0;color:#71829e">Expected return</td><td style="padding:6px 0;color:#24364b;font-weight:600">{{ $expectedReturnAt }}</td></tr>
                </table>
                @if ($approved)
                    <p style="margin:18px 0 0;padding:13px 15px;border-left:3px solid #2c9b5b;background:#f3faf5;color:#365b43;font-size:13px;line-height:1.6">
                        @if ($lateApproval)
                            Your request was approved after the requested pickup time. The one-hour pickup window and return deadline have been refreshed from now. If the new timing no longer works, submit a new request.
                        @else
                            Your equipment will be reserved for this pickup time. Please collect it from MISO within one hour; a staff member will confirm the physical handover.
                        @endif
                    </p>
                @elseif ($missed)
                    <p style="margin:18px 0 0;padding:13px 15px;border-left:3px solid #c94d54;background:#fff3f3;color:#71343a;font-size:13px;line-height:1.6">The one-hour pickup window ended before MISO confirmed collection. The equipment has been released for other requests. If you still need it, submit a new request.</p>
                @else
                    <p style="margin:18px 0 0;font-size:14px;line-height:1.6;color:#53647b">MISO was unable to approve this request.</p>
                    @if (filled($reason))
                        <div style="margin-top:12px;padding:13px 15px;border-left:3px solid #c94d54;background:#fff3f3;color:#71343a;font-size:13px;line-height:1.6"><strong>Reason:</strong> {{ $reason }}</div>
                    @endif
                    @if (filled($note))
                        <div style="margin-top:10px;padding:13px 15px;border-left:3px solid #e0ad36;background:#fff9eb;color:#594719;font-size:13px;line-height:1.6"><strong>MISO note:</strong> {{ $note }}</div>
                    @endif
                    <p style="margin:16px 0 0;font-size:13px;line-height:1.6;color:#53647b">You may submit a new request if the issue has been resolved.</p>
                @endif
                <p style="margin:26px 0 0;font-size:12px;color:#78879a">Rizal Technological University · Management Information Systems Office</p>
            </td>
        </tr>
    </table>
</body>
</html>
