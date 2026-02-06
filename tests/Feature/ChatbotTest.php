<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DialogflowService;
use App\Services\MewsAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ChatbotTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('test-token')->plainTextToken;
    }

    public function test_chatbot_requires_authentication(): void
    {
        $response = $this->postJson('/api/chatbot/message', [
            'message' => 'Do you have rooms?',
        ]);

        $response->assertStatus(401);
    }

    public function test_chatbot_validates_message_required(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->postJson('/api/chatbot/message', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['message']);
    }

    public function test_chatbot_handles_availability_intent(): void
    {
        $mockDialogflow = Mockery::mock(DialogflowService::class);
        $mockDialogflow->shouldReceive('detectIntent')
            ->once()
            ->andReturn([
                'intent' => 'CheckAvailability',
                'parameters' => [
                    'check_in' => '2026-06-01',
                    'check_out' => '2026-06-03',
                    'adults' => 2,
                ],
                'fulfillment_text' => '',
                'confidence' => 0.95,
            ]);

        $mockAvailability = Mockery::mock(MewsAvailabilityService::class);
        $mockAvailability->shouldReceive('getAvailability')
            ->once()
            ->andReturn([
                'property_id' => 'test-property',
                'check_in' => '2026-06-01',
                'check_out' => '2026-06-03',
                'nights' => 2,
                'adults' => 2,
                'currency' => 'EUR',
                'rooms' => [
                    [
                        'room_description' => 'Standard Double Room',
                        'price' => 180.00,
                        'currency' => 'EUR',
                    ],
                ],
            ]);

        $this->app->instance(DialogflowService::class, $mockDialogflow);
        $this->app->instance(MewsAvailabilityService::class, $mockAvailability);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->postJson('/api/chatbot/message', [
            'message' => 'Do you have rooms from June 1 to June 3 for 2 adults?',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'session_id',
                'intent',
                'text',
                'carousel',
                'availability',
            ])
            ->assertJson([
                'intent' => 'CheckAvailability',
            ]);

        // Verify carousel structure
        $data = $response->json();
        $this->assertNotNull($data['carousel']);
        $this->assertEquals('carousel', $data['carousel']['type']);
        $this->assertNotEmpty($data['carousel']['items']);
    }

    public function test_chatbot_handles_missing_parameters(): void
    {
        $mockDialogflow = Mockery::mock(DialogflowService::class);
        $mockDialogflow->shouldReceive('detectIntent')
            ->once()
            ->andReturn([
                'intent' => 'CheckAvailability',
                'parameters' => [
                    'adults' => 2,
                ],
                'fulfillment_text' => '',
                'confidence' => 0.80,
            ]);

        $this->app->instance(DialogflowService::class, $mockDialogflow);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->postJson('/api/chatbot/message', [
            'message' => 'I need a room for 2 adults',
        ]);

        $response->assertOk()
            ->assertJson([
                'intent' => 'CheckAvailability',
            ])
            ->assertJsonStructure([
                'missing_parameters',
            ]);
    }

    public function test_chatbot_handles_unknown_intent(): void
    {
        $mockDialogflow = Mockery::mock(DialogflowService::class);
        $mockDialogflow->shouldReceive('detectIntent')
            ->once()
            ->andReturn([
                'intent' => 'Unknown',
                'parameters' => [],
                'fulfillment_text' => '',
                'confidence' => 0,
            ]);

        $this->app->instance(DialogflowService::class, $mockDialogflow);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->postJson('/api/chatbot/message', [
            'message' => 'What is the weather like?',
        ]);

        $response->assertOk()
            ->assertJson([
                'intent' => 'Unknown',
            ]);
    }
}
