<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MewsAvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AvailabilityTest extends TestCase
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

    public function test_availability_requires_authentication(): void
    {
        $response = $this->getJson('/api/mews/availability?property_id=test&check_in=2026-06-01&check_out=2026-06-03&adults=2');

        $response->assertStatus(401);
    }

    public function test_availability_validates_required_parameters(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability');

        $response->assertStatus(422)
            ->assertJsonStructure([
                'message',
                'errors',
            ]);
    }

    public function test_availability_validates_check_out_after_check_in(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-05',
            'check_out' => '2026-06-03',
            'adults' => 2,
        ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['check_out']);
    }

    public function test_availability_validates_adults_minimum(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
            'adults' => 0,
        ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['adults']);
    }

    public function test_availability_validates_date_format(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '01-06-2026',
            'check_out' => '03-06-2026',
            'adults' => 2,
        ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['check_in', 'check_out']);
    }

    public function test_availability_returns_success_with_mock(): void
    {
        $mockService = Mockery::mock(MewsAvailabilityService::class);
        $mockService->shouldReceive('getAvailability')
            ->once()
            ->with('test-property', '2026-06-01', '2026-06-03', 2)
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
                    [
                        'room_description' => 'Superior Double Room',
                        'price' => 220.00,
                        'currency' => 'EUR',
                    ],
                ],
            ]);

        $this->app->instance(MewsAvailabilityService::class, $mockService);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
            'adults' => 2,
        ]));

        $response->assertOk()
            ->assertJsonStructure([
                'property_id',
                'check_in',
                'check_out',
                'nights',
                'adults',
                'currency',
                'rooms' => [
                    '*' => ['room_description', 'price', 'currency'],
                ],
            ])
            ->assertJson([
                'property_id' => 'test-property',
                'nights' => 2,
                'adults' => 2,
            ]);
    }

    public function test_availability_returns_empty_rooms(): void
    {
        $mockService = Mockery::mock(MewsAvailabilityService::class);
        $mockService->shouldReceive('getAvailability')
            ->once()
            ->andReturn([
                'property_id' => 'test-property',
                'check_in' => '2026-06-01',
                'check_out' => '2026-06-03',
                'nights' => 2,
                'adults' => 2,
                'currency' => 'EUR',
                'rooms' => [],
            ]);

        $this->app->instance(MewsAvailabilityService::class, $mockService);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
            'adults' => 2,
        ]));

        $response->assertOk()
            ->assertJson([
                'rooms' => [],
            ]);
    }

    public function test_availability_handles_mews_api_error(): void
    {
        $mockService = Mockery::mock(MewsAvailabilityService::class);
        $mockService->shouldReceive('getAvailability')
            ->once()
            ->andThrow(new \App\Exceptions\MewsApiException(
                'Mews API error: Service unavailable',
                502
            ));

        $this->app->instance(MewsAvailabilityService::class, $mockService);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/availability?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
            'adults' => 2,
        ]));

        $response->assertStatus(502);
    }
}
