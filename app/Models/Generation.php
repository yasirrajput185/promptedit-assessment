<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Generation extends Model
{
    use HasFactory;

    protected $fillable = [
        'pixelforge_id',
        'user_id',
        'prompt',
        'size',
        'quality',
        'reference_images',
        'idempotency_key',
        'status',
        'image_url',
        'image_url_expires_at',
        'estimated_cost_provider',
        'estimated_cost_user',
        'actual_cost_provider',
        'actual_cost_user',
        'token_usage',
        'rates_applied',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'reference_images' => 'array',
            'token_usage' => 'array',
            'rates_applied' => 'array',
            'estimated_cost_provider' => 'decimal:6',
            'estimated_cost_user' => 'decimal:6',
            'actual_cost_provider' => 'decimal:6',
            'actual_cost_user' => 'decimal:6',
            'image_url_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditTransaction(): HasOne
    {
        return $this->hasOne(CreditTransaction::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['succeeded', 'failed']);
    }
}
