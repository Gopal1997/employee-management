<x-mail::message>
# Welcome, {{ $name }}!

Your employee account has been created.

- **Employee code:** {{ $employeeCode }}
- **Login email:** {{ $email }}
@if ($temporaryPassword)
- **Temporary password:** {{ $temporaryPassword }}

Please change this password after your first login (`PUT /api/v1/auth/password`).
@else

Your administrator will share your password with you.
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
