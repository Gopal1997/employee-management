<?php

namespace App\Http\Requests\Leave;

use Illuminate\Foundation\Http\FormRequest;

class ApproveLeaveRequestRequest extends FormRequest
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
             * Optional note for the employee.
             *
             * @example Enjoy your break.
             */
            'review_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
