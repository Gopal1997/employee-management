<?php

namespace App\Http\Requests\DataTransfer;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexDataTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            /** Only imports or only exports. */
            'type' => ['nullable', Rule::enum(DataTransferType::class)],
            /** Only transfers with this status. */
            'status' => ['nullable', Rule::enum(DataTransferStatus::class)],
            /** Items per page, 1 to 100. Default: 15. */
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
