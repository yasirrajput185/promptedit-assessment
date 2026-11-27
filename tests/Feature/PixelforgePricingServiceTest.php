<?php

namespace Tests\Feature;

use App\Services\PixelforgePricingService;
use Tests\TestCase;

class PixelforgePricingServiceTest extends TestCase
{
    protected PixelforgePricingService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PixelforgePricingService();
    }

    public function test_estimate_calculates_correct_tokens_and_markup(): void
    {
        // 400 char prompt, 2 reference images, high quality, 1536x1024
        $prompt = str_repeat('a', 400);
        $referenceImages = ['https://example.com/1.png', 'https://example.com/2.png'];

        $estimate = $this->service->estimate($prompt, '1536x1024', 'high', $referenceImages);

        // Text tokens: 400 chars / 4 = 100 base + 15% variance = 115 tokens
        $this->assertEquals(115, $estimate['tokens']['input_text_tokens']);

        // Image tokens: 2 * 765 = 1530 tokens
        $this->assertEquals(1530, $estimate['tokens']['input_image_tokens']);

        // Output tokens for high 1536x1024 = 6450
        $this->assertEquals(6450, $estimate['tokens']['output_tokens']);

        // Reasoning tokens max for high = 8000
        $this->assertEquals(8000, $estimate['tokens']['reasoning_tokens']);

        // Total tokens = 115 + 1530 + 6450 + 8000 = 16095
        $this->assertEquals(16095, $estimate['tokens']['total_tokens']);

        // Provider cost:
        // (115 * 5.00 + 1530 * 10.00 + 6450 * 40.00 + 8000 * 12.50) / 1,000,000
        // (575 + 15300 + 258000 + 100000) / 1,000,000 = 373875 / 1,000,000 = 0.373875
        $this->assertEquals(0.373875, $estimate['provider_cost']);

        // User cost (+25% markup):
        // 0.373875 * 1.25 = 0.46734375 -> rounded to 0.467344
        $this->assertEquals(0.467344, $estimate['user_cost']);
    }

    public function test_calculate_actual_failed_generation_costs_zero(): void
    {
        $usage = [
            'input_text_tokens' => 100,
            'input_image_tokens' => 765,
            'output_tokens' => 1100,
            'reasoning_tokens' => 500,
        ];
        $rates = PixelforgePricingService::DEFAULT_RATES;

        $actual = $this->service->calculateActual($usage, $rates, 'failed');

        $this->assertEquals(0.0, $actual['provider_cost']);
        $this->assertEquals(0.0, $actual['user_cost']);
    }

    public function test_calculate_actual_succeeded_generation_computes_exact_markup(): void
    {
        $usage = [
            'input_text_tokens' => 200,
            'input_image_tokens' => 0,
            'output_tokens' => 1100,
            'reasoning_tokens' => 400,
        ];
        $rates = PixelforgePricingService::DEFAULT_RATES;

        $actual = $this->service->calculateActual($usage, $rates, 'succeeded');

        // Provider: (200 * 5 + 0 + 1100 * 40 + 400 * 12.50) / 1,000,000
        // (1000 + 44000 + 5000) / 1M = 50000 / 1M = 0.050000
        $this->assertEquals(0.05, $actual['provider_cost']);

        // User cost: 0.05 * 1.25 = 0.062500
        $this->assertEquals(0.0625, $actual['user_cost']);
    }
}
