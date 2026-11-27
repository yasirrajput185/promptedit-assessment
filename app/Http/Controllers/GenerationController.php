<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Services\PixelforgeClient;
use App\Services\PixelforgePricingService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    protected PixelforgeClient $client;
    protected PixelforgePricingService $pricingService;

    public function __construct(PixelforgeClient $client, PixelforgePricingService $pricingService)
    {
        $this->client = $client;
        $this->pricingService = $pricingService;
    }

    /**
     * Dashboard & Generation Studio.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $generations = $user->generations()
            ->latest()
            ->paginate(15)
            ->through(fn ($gen) => [
                'id' => $gen->id,
                'pixelforge_id' => $gen->pixelforge_id,
                'prompt' => $gen->prompt,
                'size' => $gen->size,
                'quality' => $gen->quality,
                'reference_images' => $gen->reference_images ?: [],
                'status' => $gen->status,
                'image_url' => $gen->image_url,
                'image_url_expires_at' => $gen->image_url_expires_at?->toIso8601String(),
                'estimated_cost_user' => (float) $gen->estimated_cost_user,
                'actual_cost_user' => $gen->actual_cost_user !== null ? (float) $gen->actual_cost_user : null,
                'error_message' => $gen->error_message,
                'token_usage' => $gen->token_usage,
                'created_at' => $gen->created_at->diffForHumans(),
                'completed_at' => $gen->completed_at?->diffForHumans(),
            ]);

        $rates = $this->pricingService::DEFAULT_RATES;

        return Inertia::render('Generations/Index', [
            'generations' => $generations,
            'rates' => $rates,
            'userBalance' => (float) $user->credit_balance,
            'tokensConfig' => [
                'charactersPerTextToken' => $this->pricingService::CHARACTERS_PER_TEXT_TOKEN,
                'textTokenVariancePercent' => $this->pricingService::TEXT_TOKEN_VARIANCE_PERCENT,
                'perReferenceImage' => $this->pricingService::TOKENS_PER_REFERENCE_IMAGE,
                'output' => $this->pricingService::OUTPUT_TOKENS,
                'reasoning' => $this->pricingService::REASONING_BOUNDS,
                'markupPercent' => $this->pricingService::MARKUP_PERCENT,
            ],
        ]);
    }

    /**
     * Submit a new generation.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', 'in:1024x1024,1536x1024,1024x1536'],
            'quality' => ['required', 'in:low,medium,high'],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['url', 'max:500'],
        ]);

        $user = $request->user();
        $referenceImages = $validated['reference_images'] ?? [];

        // 1. Calculate upfront estimate
        $estimate = $this->pricingService->estimate(
            $validated['prompt'],
            $validated['size'],
            $validated['quality'],
            $referenceImages
        );

        // 2. Check Balance (Stretch goal)
        if (!$user->canAfford($estimate['user_cost'])) {
            return back()->withErrors([
                'prompt' => "Insufficient credits. Estimated cost is \${$estimate['user_cost']}, but your balance is \${$user->credit_balance}. Please buy credits to continue.",
            ]);
        }

        // 3. Create local queued record with Idempotency Key
        $idempotencyKey = (string) Str::uuid();

        $generation = $user->generations()->create([
            'prompt' => $validated['prompt'],
            'size' => $validated['size'],
            'quality' => $validated['quality'],
            'reference_images' => $referenceImages,
            'idempotency_key' => $idempotencyKey,
            'status' => 'queued',
            'estimated_cost_provider' => $estimate['provider_cost'],
            'estimated_cost_user' => $estimate['user_cost'],
            'rates_applied' => $estimate['rates'],
        ]);

        // 4. Send request to Pixelforge API
        try {
            $pfResponse = $this->client->createGeneration(
                $validated['prompt'],
                $validated['size'],
                $validated['quality'],
                $referenceImages,
                $idempotencyKey,
                ['user_id' => (string) $user->id, 'local_id' => (string) $generation->id]
            );

            $generation->update([
                'pixelforge_id' => $pfResponse['id'] ?? null,
                'status' => $pfResponse['status'] ?? 'queued',
            ]);

            return back()->with('success', 'Generation submitted successfully! It is now processing.');
        } catch (Exception $e) {
            Log::error('Pixelforge generation request failed', [
                'error' => $e->getMessage(),
                'generation_id' => $generation->id,
            ]);

            $generation->update([
                'status' => 'failed',
                'actual_cost_provider' => 0.0,
                'actual_cost_user' => 0.0,
                'error_message' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'prompt' => "Pixelforge API rejected request: {$e->getMessage()}",
            ]);
        }
    }

    /**
     * Poll generation status (fallback if webhook is delayed).
     */
    public function checkStatus(Generation $generation)
    {
        if ($generation->isFinal() || !$generation->pixelforge_id) {
            return response()->json($generation);
        }

        try {
            $data = $this->client->getGeneration($generation->pixelforge_id);
            $status = $data['status'] ?? $generation->status;

            if ($status === 'succeeded' && !$generation->isFinal()) {
                $usage = $data['usage'] ?? [];
                $rates = $data['rates'] ?? [];
                $costs = $this->pricingService->calculateActual($usage, $rates, 'succeeded');

                $generation->update([
                    'status' => 'succeeded',
                    'image_url' => $data['image_url'] ?? null,
                    'actual_cost_provider' => $costs['provider_cost'],
                    'actual_cost_user' => $costs['user_cost'],
                    'token_usage' => $usage,
                    'completed_at' => now(),
                ]);

                if ($generation->user && $costs['user_cost'] > 0 && !$generation->creditTransaction()->exists()) {
                    $generation->user->charge($costs['user_cost'], $generation, "Image Generation: {$generation->id}");
                }
            } elseif ($status === 'failed') {
                $generation->update([
                    'status' => 'failed',
                    'actual_cost_provider' => 0.0,
                    'actual_cost_user' => 0.0,
                    'error_message' => $data['error']['message'] ?? 'Generation failed.',
                ]);
            }
        } catch (Exception $e) {
            Log::warning("Status check failed for {$generation->id}: {$e->getMessage()}");
        }

        return response()->json($generation->fresh());
    }

    /**
     * Stretch Goal: Buy Mock Credits.
     */
    public function buyCredits(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'in:5,10,25,50'],
        ]);

        $user = $request->user();
        $user->deposit((float) $validated['amount'], 'User purchased credits (Mock payment)');

        return back()->with('success', "Added \${$validated['amount']} credits to your balance!");
    }
}
