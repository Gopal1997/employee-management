<?php

namespace App\Http\Requests\DataTransfer;

use Illuminate\Foundation\Http\FormRequest;

class ImportEmployeesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Role is checked by the role:admin,hr route middleware.
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            /** CSV file, at most 2 MB and 1000 rows. Columns as in the template. */
            'file' => ['required', 'file', 'extensions:csv,txt', 'mimes:csv,txt', 'max:2048'],
        ];
    }
}
