<?php

namespace App\Http\Requests\Leave;

use Illuminate\Foundation\Http\FormRequest;

class RejectLeaveRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permission by route middleware; the reviewer by LeaveRequestPolicy::review.
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /**
             * Why it was rejected; required and shown to the employee.
             *
             * @example Release week, please pick other dates.
             */
            'review_note' => ['required', 'string', 'max:500'],
        ];
    }
}
