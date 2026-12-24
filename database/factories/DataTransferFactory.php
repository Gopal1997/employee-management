<?php

namespace Database\Factories;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use App\Models\DataTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DataTransfer>
 */
class DataTransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->admin(),
            'type' => DataTransferType::Export,
            'status' => DataTransferStatus::Pending,
        ];
    }

    public function completedExport(string $filePath): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => DataTransferType::Export,
            'status' => DataTransferStatus::Completed,
            'file_path' => $filePath,
            'completed_at' => now(),
        ]);
    }
}
