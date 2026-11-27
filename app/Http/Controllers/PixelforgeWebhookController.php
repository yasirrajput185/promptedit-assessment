<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\PixelforgePricingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    protected PixelforgePricingService $pricingService;

    public function __construct(PixelforgePricingService $pricingService)
    {
        $this->pricingService = $pricingService;
    }

    public function __invoke(Request $request): Response
    {
        // 1. Raw body verification before any decoding
        $payload = $request->getContent();
        $signatureHeader = (string) $request->header('Pixelforge-Signature');

        $signature = [];
        foreach (explode(',', $signatureHeader) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $signature[$key] = $value;
        }

        $timestamp = (int) ($signature['t'] ?? 0);
        $secret = (string) config('services.pixelforge.webhook_secret');
        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        if (!hash_equals($expected, $signature['v1'] ?? '') || abs(time() - $timestamp) > 300) {
            Log::warning('Pixelforge webhook signature verification failed', [
                'received' => $signature['v1'] ?? '',
                'timestamp' => $timestamp,
            ]);
            abort(400, 'Invalid Pixelforge signature.');
        }

        $event = json_decode($payload, true);
        if (!$event || !isset($event['id'])) {
            abort(400, 'Invalid event payload structure.');
        }

        $eventId = (string) ($request->header('Pixelforge-Event-Id') ?: $event['id']);
        $eventType = (string) ($request->header('Pixelforge-Event-Type') ?: ($event['type'] ?? ''));
        $deliveryAttempt = (int) ($request->header('Pixelforge-Delivery-Attempt') ?: 1);

        // 2. Strict Idempotency / Deduplication check
        // If this event was already processed, respond 204 immediately without modifying state or charges.
        if (WebhookEvent::where('event_id', $eventId)->exists()) {
            Log::info("Duplicate webhook event ignored: {$eventId} (Attempt {$deliveryAttempt})");
            return response()->noContent();
        }

        // 3. Process event inside atomic database transaction
        DB::transaction(function () use ($event, $eventId, $eventType, $deliveryAttempt) {
            // Record event to prevent replay / duplicate executions
            WebhookEvent::create([
                'event_id' => $eventId,
                'event_type' => $eventType,
                'delivery_attempt' => $deliveryAttempt,
                'pixelforge_id' => $event['data']['id'] ?? null,
                'payload' => $event,
                'processed_at' => now(),
            ]);

            $genData = $event['data'] ?? [];
            $pixelforgeId = $genData['id'] ?? null;

            if (!$pixelforgeId) {
                return;
            }

            // Find matching generation record
            $generation = Generation::where('pixelforge_id', $pixelforgeId)->first();
            if (!$generation) {
                Log::warning("Generation record not found for webhook: {$pixelforgeId}");
                return;
            }

            // Handle Out-of-Order Webhooks:
            // If already completed or failed, do NOT revert back to 'processing'
            if ($generation->isFinal() && $eventType === 'generation.processing') {
                Log::info("Ignoring out-of-order 'processing' event for final generation: {$pixelforgeId}");
                return;
            }

            if ($eventType === 'generation.processing') {
                $generation->update([
                    'status' => 'processing',
                    'started_at' => isset($genData['started_at']) ? Carbon::parse($genData['started_at']) : now(),
                ]);
                return;
            }

            if ($eventType === 'generation.succeeded') {
                $usage = $genData['usage'] ?? [];
                $rates = $genData['rates'] ?? [];

                $costs = $this->pricingService->calculateActual($usage, $rates, 'succeeded');

                $generation->update([
                    'status' => 'succeeded',
                    'image_url' => $genData['image_url'] ?? null,
                    'image_url_expires_at' => isset($genData['image_url_expires_at']) ? Carbon::parse($genData['image_url_expires_at']) : null,
                    'actual_cost_provider' => $costs['provider_cost'],
                    'actual_cost_user' => $costs['user_cost'],
                    'token_usage' => $usage,
                    'rates_applied' => $rates,
                    'completed_at' => isset($genData['completed_at']) ? Carbon::parse($genData['completed_at']) : now(),
                ]);

                // Charge user credits (Atomic wallet deduction)
                $user = $generation->user;
                if ($user && $costs['user_cost'] > 0 && !$generation->creditTransaction()->exists()) {
                    $user->charge($costs['user_cost'], $generation, "Image Generation: {$generation->id}");
                }
                return;
            }

            if ($eventType === 'generation.failed') {
                // Rule: Generations that fail cost strictly $0.00
                $generation->update([
                    'status' => 'failed',
                    'actual_cost_provider' => 0.0,
                    'actual_cost_user' => 0.0,
                    'error_message' => $genData['error']['message'] ?? 'Generation failed during processing.',
                    'completed_at' => isset($genData['completed_at']) ? Carbon::parse($genData['completed_at']) : now(),
                ]);
                return;
            }
        });

        return response()->noContent();
    }
}
