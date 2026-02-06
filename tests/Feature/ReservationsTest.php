<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MewsReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ReservationsTest extends TestCase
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

    public function test_reservations_requires_authentication(): void
    {
        $response = $this->getJson('/api/mews/reservations?property_id=test&check_in=2026-06-01');

        $response->assertStatus(401);
    }

    public function test_reservations_validates_required_parameters(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/reservations');

        $response->assertStatus(422)
            ->assertJsonStructure([
                'message',
                'errors',
            ]);
    }

    public function test_reservations_validates_property_id_required(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/reservations?' . http_build_query([
            'check_in' => '2026-06-01',
        ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['property_id']);
    }

    public function test_reservations_validates_invalid_status(): void
    {
        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/reservations?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'status' => 'invalid-status',
        ]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_reservations_returns_success_with_mock(): void
    {
        $mockService = Mockery::mock(MewsReservationService::class);
        $mockService->shouldReceive('getReservations')
            ->once()
            ->with('test-property', '2026-06-01', null, 'confirmed')
            ->andReturn([
                'property_id' => 'test-property',
                'check_in' => '2026-06-01',
                'status' => 'confirmed',
                'reservations' => [
                    [
                        'reservation_id' => 'res_987654',
                        'status' => 'confirmed',
                        'first_name' => 'John',
                        'last_name' => 'Doe',
                        'email' => 'john.doe@email.com',
                        'phone_number' => '+351912345678',
                        'booking_channel' => 'Connector API',
                        'room_state' => 'assigned',
                        'room_number' => '204',
                        'room_type' => 'Double Room',
                        'room_category' => 'Room',
                        'check_in' => '2026-06-01',
                        'check_out' => '2026-06-03',
                    ],
                ],
            ]);

        $this->app->instance(MewsReservationService::class, $mockService);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/reservations?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'status' => 'confirmed',
        ]));

        $response->assertOk()
            ->assertJsonStructure([
                'property_id',
                'check_in',
                'status',
                'reservations' => [
                    '*' => [
                        'reservation_id',
                        'status',
                        'first_name',
                        'last_name',
                        'email',
                        'phone_number',
                        'booking_channel',
                        'room_state',
                        'room_number',
                        'room_type',
                        'room_category',
                        'check_in',
                        'check_out',
                    ],
                ],
            ]);
    }

    public function test_reservations_accepts_optional_check_out(): void
    {
        $mockService = Mockery::mock(MewsReservationService::class);
        $mockService->shouldReceive('getReservations')
            ->once()
            ->with('test-property', '2026-06-01', '2026-06-03', null)
            ->andReturn([
                'property_id' => 'test-property',
                'check_in' => '2026-06-01',
                'check_out' => '2026-06-03',
                'reservations' => [],
            ]);

        $this->app->instance(MewsReservationService::class, $mockService);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/reservations?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
        ]));

        $response->assertOk();
    }

    public function test_reservations_handles_mews_api_error(): void
    {
        $mockService = Mockery::mock(MewsReservationService::class);
        $mockService->shouldReceive('getReservations')
            ->once()
            ->andThrow(new \App\Exceptions\MewsApiException(
                'Mews API error: Service unavailable',
                502
            ));

        $this->app->instance(MewsReservationService::class, $mockService);

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
        ])->getJson('/api/mews/reservations?' . http_build_query([
            'property_id' => 'test-property',
            'check_in' => '2026-06-01',
        ]));

        $response->assertStatus(502);
    }
}
