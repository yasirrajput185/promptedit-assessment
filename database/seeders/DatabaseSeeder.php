<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Primary Candidate Account
        User::updateOrCreate(
            ['email' => 'yasirrajput185@gmail.com'],
            [
                'name' => 'Rao Yasir Tahir',
                'password' => Hash::make('password'),
                'credit_balance' => 50.000000,
                'is_admin' => true,
            ]
        );

        // Reviewer Demo Account for PromptEdit CTO / Evaluators
        User::updateOrCreate(
            ['email' => 'demo@promptedit.com'],
            [
                'name' => 'PromptEdit Evaluator',
                'password' => Hash::make('password'),
                'credit_balance' => 50.000000,
                'is_admin' => true,
            ]
        );
    }
}
