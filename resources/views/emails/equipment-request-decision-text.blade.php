EVENTORA · Rizal Technological University MISO

Hello {{ $recipientName }},

{{ $customMessage }}
Equipment: {{ $equipmentName }} (quantity: {{ $quantity }})
Department: {{ $department }}
Requested pickup: {{ $startsAt }}
@if ($lateApproval)
Collect by: {{ $pickupDeadlineAt }}
@endif
Expected return: {{ $expectedReturnAt }}

@if ($approved)
@if ($lateApproval)
MISO approved your request after its requested pickup time and refreshed the one-hour pickup window and return deadline from now. If the new timing does not work, submit a new request.
@else
Your equipment will be reserved for this pickup time. Collect it from MISO within one hour; a staff member will confirm the physical handover.
@endif
@elseif ($missed)
The one-hour pickup window ended before MISO confirmed collection. The equipment has been released for other requests. If you still need it, submit a new request.
@else
Reason: {{ $reason }}
@if (filled($note))
MISO note: {{ $note }}
@endif
You may submit a new request if the issue has been resolved.
@endif

Rizal Technological University · Management Information Systems Office
