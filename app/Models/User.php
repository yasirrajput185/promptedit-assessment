<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'credit_balance',
        'is_admin',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'credit_balance' => 'decimal:6',
            'is_admin' => 'boolean',
        ];
    }

    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class)->latest();
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class)->latest();
    }

    public function canAfford(float $amount): bool
    {
        return (float) $this->credit_balance >= $amount;
    }

    public function deposit(float $amount, string $description = 'Credit Purchase'): CreditTransaction
    {
        return DB::transaction(function () use ($amount, $description) {
            $this->credit_balance = bcadd((string) $this->credit_balance, (string) $amount, 6);
            $this->save();

            return $this->creditTransactions()->create([
                'type' => 'deposit',
                'amount' => $amount,
                'balance_after' => $this->credit_balance,
                'description' => $description,
            ]);
        });
    }

    public function charge(float $amount, ?Generation $generation = null, string $description = 'Generation Charge'): CreditTransaction
    {
        return DB::transaction(function () use ($amount, $generation, $description) {
            $this->credit_balance = bcsub((string) $this->credit_balance, (string) $amount, 6);
            $this->save();

            return $this->creditTransactions()->create([
                'generation_id' => $generation?->id,
                'type' => 'charge',
                'amount' => $amount,
                'balance_after' => $this->credit_balance,
                'description' => $description,
            ]);
        });
    }
}
