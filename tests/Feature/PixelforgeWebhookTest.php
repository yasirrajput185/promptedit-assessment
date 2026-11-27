<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected string $webhookSecret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create([
            'credit_balance' => 20.00,
        ]);
        $this->webhookSecret = 'test_webhook_secret_key_12345';
        config(['services.pixelforge.webhook_secret' => $this->webhookSecret]);
    }

    protected function createSignedHeaders(string $payload, ?int $timestamp = null): array
    {
        $timestamp = $timestamp ?: time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $this->webhookSecret);

        return [
            'Pixelforge-Signature' => "t={$timestamp},v1={$signature}",
            'Content-Type' => 'application/json',
        ];
    }

    public function test_rejects_webhook_with_invalid_signature(): void
    {
        $payload = json_encode(['id' => 'evt_test_1', 'type' => 'generation.succeeded']);
        $headers = [
            'Pixelforge-Signature' => 't=' . time() . ',v1=fake_signature_hash',
            'Content-Type' => 'application/json',
        ];

        $response = $this->call('POST', '/webhooks/pixelforge', [], [], [], $this->transformHeadersToServerVars($headers), $payload);

        $response->assertStatus(400);
    }

    public function test_rejects_webhook_with_expired_timestamp(): void
    {
        $payload = json_encode(['id' => 'evt_test_2', 'type' => 'generation.succeeded']);
        $expiredTimestamp = time() - 400; // > 300 seconds
        $headers = $this->createSignedHeaders($payload, $expiredTimestamp);

        $response = $this->call('POST', '/webhooks/pixelforge', [], [], [], $this->transformHeadersToServerVars($headers), $payload);

        $response->assertStatus(400);
    }

    public function test_processes_valid_succeeded_webhook_and_charges_user(): void
    {
        $generation = Generation::create([
            'user_id' => $this->user->id,
            'pixelforge_id' => 'gen_01JC2Z8Q4N',
            'prompt' => 'Cyberpunk city at dusk',
            'idempotency_key' => 'idem_key_123',
            'status' => 'queued',
            'estimated_cost_user' => 0.05,
        ]);

        $payload = json_encode([
            'id' => 'evt_succ_1',
            'type' => 'generation.succeeded',
            'data' => [
                'id' => 'gen_01JC2Z8Q4N',
                'status' => 'succeeded',
                'image_url' => 'https://pixelforge.promptedit.dev/images/gen_1.png',
                'usage' => [
                    'input_text_tokens' => 100,
                    'input_image_tokens' => 0,
                    'output_tokens' => 1100,
                    'reasoning_tokens' => 300,
                ],
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'completed_at' => now()->toIso8601String(),
            ],
        ]);

        $headers = $this->createSignedHeaders($payload);
        $headers['Pixelforge-Event-Id'] = 'evt_succ_1';
        $headers['Pixelforge-Event-Type'] = 'generation.succeeded';

        $response = $this->call('POST', '/webhooks/pixelforge', [], [], [], $this->transformHeadersToServerVars($headers), $payload);

        $response->assertStatus(204);

        $generation->refresh();
        $this->assertEquals('succeeded', $generation->status);
        $this->assertNotNull($generation->actual_cost_user);
        $this->assertGreaterThan(0, $generation->actual_cost_user);

        // Check user balance deduction
        $this->user->refresh();
        $this->assertEquals(20.00 - $generation->actual_cost_user, (float) $this->user->credit_balance);
    }

    public function test_webhook_deduplication_ignores_duplicate_delivery(): void
    {
        $generation = Generation::create([
            'user_id' => $this->user->id,
            'pixelforge_id' => 'gen_01JC_DUP',
            'prompt' => 'Duplicate test prompt',
            'idempotency_key' => 'idem_dup_123',
            'status' => 'queued',
        ]);

        $payload = json_encode([
            'id' => 'evt_dup_99',
            'type' => 'generation.succeeded',
            'data' => [
                'id' => 'gen_01JC_DUP',
                'status' => 'succeeded',
                'usage' => [
                    'input_text_tokens' => 50,
                    'input_image_tokens' => 0,
                    'output_tokens' => 1100,
                    'reasoning_tokens' => 200,
                ],
            ],
        ]);

        $headers = $this->createSignedHeaders($payload);
        $headers['Pixelforge-Event-Id'] = 'evt_dup_99';

        // 1st delivery
        $res1 = $this->call('POST', '/webhooks/pixelforge', [], [], [], $this->transformHeadersToServerVars($headers), $payload);
        $res1->assertStatus(204);

        $this->user->refresh();
        $balanceAfterFirst = (float) $this->user->credit_balance;

        // 2nd delivery (Simulating duplicate attempt)
        $headers['Pixelforge-Delivery-Attempt'] = '2';
        $res2 = $this->call('POST', '/webhooks/pixelforge', [], [], [], $this->transformHeadersToServerVars($headers), $payload);
        $res2->assertStatus(204);

        // Balance must remain unchanged!
        $this->user->refresh();
        $this->assertEquals($balanceAfterFirst, (float) $this->user->credit_balance);

        // Only 1 webhook event recorded
        $this->assertEquals(1, WebhookEvent::where('event_id', 'evt_dup_99')->count());
    }

    public function test_failed_webhook_costs_zero(): void
    {
        $generation = Generation::create([
            'user_id' => $this->user->id,
            'pixelforge_id' => 'gen_01JC_FAIL',
            'prompt' => 'A photo with [fail] directive',
            'idempotency_key' => 'idem_fail_123',
            'status' => 'processing',
        ]);

        $payload = json_encode([
            'id' => 'evt_fail_1',
            'type' => 'generation.failed',
            'data' => [
                'id' => 'gen_01JC_FAIL',
                'status' => 'failed',
                'error' => ['message' => 'Simulated backend failure'],
            ],
        ]);

        $headers = $this->createSignedHeaders($payload);
        $headers['Pixelforge-Event-Id'] = 'evt_fail_1';

        $res = $this->call('POST', '/webhooks/pixelforge', [], [], [], $this->transformHeadersToServerVars($headers), $payload);
        $res->assertStatus(204);

        $generation->refresh();
        $this->assertEquals('failed', $generation->status);
        $this->assertEquals(0.0, (float) $generation->actual_cost_user);
        $this->assertEquals(0.0, (float) $generation->actual_cost_provider);

        // User balance must NOT be charged
        $this->user->refresh();
        $this->assertEquals(20.00, (float) $this->user->credit_balance);
    }
}
