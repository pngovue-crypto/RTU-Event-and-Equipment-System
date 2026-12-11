EVENTORA · Rizal Technological University MISO

Hello {{ $recipientName }},

{{ $customMessage }}
Event: {{ $eventTitle }}
Department: {{ $department }}
Venue: {{ $venue }}
Schedule: {{ $startsAt }} to {{ $endsAt }}

@if ($approved)
Your event is now included in the approved university schedule.
@else
MISO was unable to approve this request.
@if (filled($remarks))
MISO remarks: {{ $remarks }}
@endif
You may update your request details and submit a new request if needed.
@endif

Rizal Technological University · Management Information Systems Office
