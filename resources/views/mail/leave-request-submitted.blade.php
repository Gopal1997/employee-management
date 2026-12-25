<x-mail::message>
# New leave request

Hello {{ $approverName }},

**{{ $leaveRequest->employee->user->name }}** ({{ $leaveRequest->employee->employee_code }}) has requested leave.

<x-mail::table>
| | |
|:--|:--|
| Type | {{ $leaveRequest->leaveType->name }} |
| From | {{ $leaveRequest->start_date->format('D, d M Y') }} |
| To | {{ $leaveRequest->end_date->format('D, d M Y') }} |
| Working days | {{ $leaveRequest->total_days }} |
</x-mail::table>

**Reason:** {{ $leaveRequest->reason }}

Approve or reject it with `PATCH /api/v1/leave-requests/{{ $leaveRequest->id }}/approve` or `/reject`.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
