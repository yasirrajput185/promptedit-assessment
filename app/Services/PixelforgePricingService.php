<?php

namespace App\Services;

class PixelforgePricingService
{
    public const MARKUP_PERCENT = 25.0; // 25% user markup

    // Published rates per 1M (1,000,000) tokens in USD
    public const DEFAULT_RATES = [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ];

    public const CHARACTERS_PER_TEXT_TOKEN = 4;
    public const TEXT_TOKEN_VARIANCE_PERCENT = 15;
    public const TOKENS_PER_REFERENCE_IMAGE = 765;

    public const OUTPUT_TOKENS = [
        'low' => [
            '1024x1024' => 280,
            '1536x1024' => 420,
            '1024x1536' => 420,
        ],
        'medium' => [
            '1024x1024' => 1100,
            '1536x1024' => 1650,
            '1024x1536' => 1650,
        ],
        'high' => [
            '1024x1024' => 4300,
            '1536x1024' => 6450,
            '1024x1536' => 6450,
        ],
    ];

    public const REASONING_BOUNDS = [
        'low' => [0, 500],
        'medium' => [200, 2000],
        'high' => [1000, 8000],
    ];

    /**
     * Estimate token usage and costs before submitting to Pixelforge.
     */
    public function estimate(string $prompt, string $size = '1024x1024', string $quality = 'medium', array $referenceImages = [], ?array $rates = null): array
    {
        $rates = $rates ?: self::DEFAULT_RATES;
        $size = in_array($size, ['1024x1024', '1536x1024', '1024x1536']) ? $size : '1024x1024';
        $quality = in_array($quality, ['low', 'medium', 'high']) ? $quality : 'medium';

        // 1. Input text tokens with 15% variance buffer
        $charCount = mb_strlen($prompt);
        $baseTokens = (int) ceil($charCount / self::CHARACTERS_PER_TEXT_TOKEN);
        $textTokens = (int) ceil($baseTokens * (100 + self::TEXT_TOKEN_VARIANCE_PERCENT) / 100);

        // 2. Input image tokens
        $imageTokens = count($referenceImages) * self::TOKENS_PER_REFERENCE_IMAGE;

        // 3. Output tokens from lookup table
        $outputTokens = self::OUTPUT_TOKENS[$quality][$size] ?? 1100;

        // 4. Reasoning tokens (using maximum worst-case bound for conservative estimate)
        $reasoningTokens = self::REASONING_BOUNDS[$quality][1] ?? 2000;

        $totalTokens = $textTokens + $imageTokens + $outputTokens + $reasoningTokens;

        // Calculate costs in nanodollars / exact decimals
        $textCost = ($textTokens * (float) $rates['input_text_tokens']) / 1000000;
        $imageCost = ($imageTokens * (float) $rates['input_image_tokens']) / 1000000;
        $outputCost = ($outputTokens * (float) $rates['output_tokens']) / 1000000;
        $reasoningCost = ($reasoningTokens * (float) $rates['reasoning_tokens']) / 1000000;

        $providerEstimate = $textCost + $imageCost + $outputCost + $reasoningCost;
        $userEstimate = $providerEstimate * (1 + (self::MARKUP_PERCENT / 100));

        return [
            'tokens' => [
                'input_text_tokens' => $textTokens,
                'input_image_tokens' => $imageTokens,
                'output_tokens' => $outputTokens,
                'reasoning_tokens' => $reasoningTokens,
                'total_tokens' => $totalTokens,
            ],
            'rates' => $rates,
            'provider_cost' => round($providerEstimate, 6),
            'user_cost' => round($userEstimate, 6),
            'markup_percent' => self::MARKUP_PERCENT,
        ];
    }

    /**
     * Calculate actual costs once generation finishes (from usage object).
     */
    public function calculateActual(array $usage, array $rates, string $status): array
    {
        // Rule: Generations that fail cost nothing ($0.00)
        if ($status === 'failed') {
            return [
                'provider_cost' => 0.0,
                'user_cost' => 0.0,
                'markup_percent' => self::MARKUP_PERCENT,
            ];
        }

        $rates = array_merge(self::DEFAULT_RATES, $rates);

        $textTokens = (int) ($usage['input_text_tokens'] ?? 0);
        $imageTokens = (int) ($usage['input_image_tokens'] ?? 0);
        $outputTokens = (int) ($usage['output_tokens'] ?? 0);
        $reasoningTokens = (int) ($usage['reasoning_tokens'] ?? 0);

        $textCost = ($textTokens * (float) $rates['input_text_tokens']) / 1000000;
        $imageCost = ($imageTokens * (float) $rates['input_image_tokens']) / 1000000;
        $outputCost = ($outputTokens * (float) $rates['output_tokens']) / 1000000;
        $reasoningCost = ($reasoningTokens * (float) $rates['reasoning_tokens']) / 1000000;

        $providerActual = $textCost + $imageCost + $outputCost + $reasoningCost;
        $userActual = $providerActual * (1 + (self::MARKUP_PERCENT / 100));

        return [
            'provider_cost' => round($providerActual, 6),
            'user_cost' => round($userActual, 6),
            'markup_percent' => self::MARKUP_PERCENT,
        ];
    }
}
