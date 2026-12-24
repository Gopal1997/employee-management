<?php

namespace App\Models;

use App\Enums\DataTransferStatus;
use App\Enums\DataTransferType;
use Database\Factories\DataTransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A background employee import or export, with its progress and row errors.
 *
 * @property int $id
 * @property int $user_id
 * @property DataTransferType $type
 * @property DataTransferStatus $status
 * @property string|null $file_path
 * @property string|null $original_name
 * @property array<string, mixed>|null $filters
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $failed_rows
 * @property list<array{row: int, errors: array<string, list<string>>}>|null $errors
 * @property Carbon|null $completed_at
 * @property-read User $user
 */
class DataTransfer extends Model
{
    /** @use HasFactory<DataTransferFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'status',
        'file_path',
        'original_name',
        'filters',
        'total_rows',
        'processed_rows',
        'failed_rows',
        'errors',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => DataTransferType::class,
            'status' => DataTransferStatus::class,
            'filters' => 'array',
            'errors' => 'array',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'failed_rows' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
