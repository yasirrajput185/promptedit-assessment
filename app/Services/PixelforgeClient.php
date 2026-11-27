<?php

namespace App\Services;

use Exception;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PixelforgeClient
{
    protected string $baseUrl;
    protected string $apiKey;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.pixelforge.base_url', 'https://pixelforge.promptedit.dev/v1'), '/');
        $this->apiKey = (string) config('services.pixelforge.api_key');
    }

    protected function client(int $timeout = 30)
    {
        $request = Http::withToken($this->apiKey)
            ->baseUrl($this->baseUrl)
            ->timeout($timeout)
            ->acceptJson()
            ->withHeaders([
                'User-Agent' => 'PromptEdit-Studio/1.0',
            ]);

        if (config('app.env') === 'local' || env('PIXELFORGE_VERIFY_SSL', true) === false) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    /**
     * Submit a new generation request with Idempotency-Key.
     */
    public function createGeneration(
        string $prompt,
        string $size = '1024x1024',
        string $quality = 'medium',
        array $referenceImages = [],
        ?string $idempotencyKey = null,
        array $metadata = []
    ): array {
        $idempotencyKey = $idempotencyKey ?: (string) \Illuminate\Support\Str::uuid();

        $payload = [
            'prompt' => $prompt,
            'size' => $size,
            'quality' => $quality,
        ];

        if (!empty($referenceImages)) {
            $payload['reference_images'] = array_values($referenceImages);
        }

        if (!empty($metadata)) {
            $payload['metadata'] = $metadata;
        }

        $response = $this->client()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/generations', $payload);

        if (!$response->successful()) {
            $this->handleError($response, 'createGeneration');
        }

        return $response->json();
    }

    /**
     * Retrieve status and usage of a specific generation.
     */
    public function getGeneration(string $id): array
    {
        $response = $this->client()->get("/generations/{$id}");

        if (!$response->successful()) {
            $this->handleError($response, "getGeneration: {$id}");
        }

        return $response->json();
    }

    /**
     * Fetch current live rates from Pixelforge.
     */
    public function getPricing(): array
    {
        $response = Http::baseUrl($this->baseUrl)
            ->timeout(10)
            ->acceptJson()
            ->get('/pricing');

        if (!$response->successful()) {
            return PixelforgePricingService::DEFAULT_RATES;
        }

        $data = $response->json();
        return $data['rates'] ?? PixelforgePricingService::DEFAULT_RATES;
    }

    /**
     * Fetch usage reports from Pixelforge for reconciliation (Admin Report).
     */
    public function getUsage(?string $startDate = null, ?string $endDate = null): array
    {
        $query = [];
        if ($startDate) $query['start_date'] = $startDate;
        if ($endDate) $query['end_date'] = $endDate;

        $response = $this->client()->get('/usage', $query);

        if (!$response->successful()) {
            $this->handleError($response, 'getUsage');
        }

        return $response->json();
    }

    protected function handleError(Response $response, string $context): void
    {
        $status = $response->status();
        $errorBody = $response->json();
        $message = $errorBody['error']['message'] ?? $response->body() ?? 'Unknown Pixelforge API error';

        Log::error("Pixelforge API error during {$context}", [
            'status' => $status,
            'body' => $errorBody,
        ]);

        throw new Exception("Pixelforge API error [{$status}]: {$message}", $status);
    }
}
