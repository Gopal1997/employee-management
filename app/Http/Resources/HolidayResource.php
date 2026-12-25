<?php

namespace App\Http\Resources;

use App\Models\Holiday;
use Illuminate\Http\Request;

/**
 * @mixin Holiday
 */
class HolidayResource extends BaseResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'date' => $this->date->format('Y-m-d'),
            /** Day name, e.g. Friday. */
            'day' => $this->date->format('l'),
            'description' => $this->description,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
