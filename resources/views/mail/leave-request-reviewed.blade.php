<x-mail::message>
# Leave {{ $leaveRequest->status->value }}

Hello {{ $leaveRequest->employee->user->name }},

Your {{ $leaveRequest->leaveType->name }} from {{ $leaveRequest->start_date->format('d M Y') }} to {{ $leaveRequest->end_date->format('d M Y') }} ({{ $leaveRequest->total_days }} working day(s)) was **{{ $leaveRequest->status->value }}**@if ($leaveRequest->reviewer) by {{ $leaveRequest->reviewer->name }}@endif.

@if ($leaveRequest->review_note)
**Note:** {{ $leaveRequest->review_note }}
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
