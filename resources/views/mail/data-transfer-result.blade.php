<x-mail::message>
# Employee {{ $transfer->type->value }} {{ $transfer->status->value }}

Your employee {{ $transfer->type->value }} (#{{ $transfer->id }}) has finished with the status **{{ $transfer->status->value }}**.

<x-mail::table>
| Rows | Count |
|:-----|------:|
| Total | {{ $transfer->total_rows }} |
| Succeeded | {{ $transfer->processed_rows }} |
| Failed | {{ $transfer->failed_rows }} |
</x-mail::table>

@if ($transfer->type->value === 'export' && $transfer->status->value === 'completed')
Download the file with `GET /api/v1/data-transfers/{{ $transfer->id }}/download`.
@else
See the details and any row errors with `GET /api/v1/data-transfers/{{ $transfer->id }}`.
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
