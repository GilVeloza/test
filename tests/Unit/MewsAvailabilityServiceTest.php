<?php

namespace Tests\Unit;

use App\Services\MewsAvailabilityService;
use App\Services\MewsApiClient;
use Mockery;
use Tests\TestCase;

class MewsAvailabilityServiceTest extends TestCase
{
    public function test_get_availability_returns_formatted_response(): void
    {
        $mockClient = Mockery::mock(MewsApiClient::class);

        // Mock getServiceAvailability
        $mockClient->shouldReceive('getServiceAvailability')
            ->once()
            ->andReturn([
                'CategoryAvailabilities' => [
                    [
                        'CategoryId' => 'cat-1',
                        'Availabilities' => [3, 2],
                    ],
                    [
                        'CategoryId' => 'cat-2',
                        'Availabilities' => [0, 1],
                    ],
                ],
                'TimeUnitStartsUtc' => [
                    '2026-06-01T00:00:00Z',
                    '2026-06-02T00:00:00Z',
                ],
            ]);

        // Mock getResources
        $mockClient->shouldReceive('getResources')
            ->once()
            ->andReturn([
                'ResourceCategories' => [
                    [
                        'Id' => 'cat-1',
                        'Name' => 'Standard Double Room',
                        'NormalBedCount' => 2,
                        'ExtraBedCount' => 1,
                        'Type' => 'Room',
                    ],
                    [
                        'Id' => 'cat-2',
                        'Name' => 'Single Room',
                        'NormalBedCount' => 1,
                        'ExtraBedCount' => 0,
                        'Type' => 'Room',
                    ],
                ],
            ]);

        // Mock getRates
        $mockClient->shouldReceive('getRates')
            ->once()
            ->andReturn([
                'Rates' => [
                    [
                        'Id' => 'rate-1',
                        'IsActive' => true,
                        'IsPublic' => true,
                        'Name' => 'Fully Flexible',
                    ],
                ],
            ]);

        // Mock getRatePricing
        $mockClient->shouldReceive('getRatePricing')
            ->once()
            ->andReturn([
                'Currency' => 'EUR',
                'BaseAmountPrices' => [
                    ['GrossValue' => 100, 'NetValue' => 93.46],
                    ['GrossValue' => 100, 'NetValue' => 93.46],
                ],
                'CategoryPrices' => [
                    [
                        'CategoryId' => 'cat-1',
                        'AmountPrices' => [
                            ['GrossValue' => 90, 'NetValue' => 84],
                            ['GrossValue' => 90, 'NetValue' => 84],
                        ],
                    ],
                ],
            ]);

        $service = new MewsAvailabilityService($mockClient);

        $result = $service->getAvailability('service-1', '2026-06-01', '2026-06-03', 2);

        $this->assertEquals('service-1', $result['property_id']);
        $this->assertEquals('2026-06-01', $result['check_in']);
        $this->assertEquals('2026-06-03', $result['check_out']);
        $this->assertEquals(2, $result['nights']);
        $this->assertEquals(2, $result['adults']);
        $this->assertArrayHasKey('rooms', $result);

        // cat-1 should be available (has availability > 0 for all nights and capacity >= 2)
        // cat-2 should NOT be available (first night has 0 availability)
        $roomDescriptions = array_column($result['rooms'], 'room_description');
        $this->assertContains('Standard Double Room', $roomDescriptions);
        $this->assertNotContains('Single Room', $roomDescriptions);
    }

    public function test_filters_rooms_by_adult_capacity(): void
    {
        $mockClient = Mockery::mock(MewsApiClient::class);

        $mockClient->shouldReceive('getServiceAvailability')
            ->once()
            ->andReturn([
                'CategoryAvailabilities' => [
                    [
                        'CategoryId' => 'cat-single',
                        'Availabilities' => [5],
                    ],
                    [
                        'CategoryId' => 'cat-double',
                        'Availabilities' => [3],
                    ],
                ],
                'TimeUnitStartsUtc' => ['2026-06-01T00:00:00Z'],
            ]);

        $mockClient->shouldReceive('getResources')
            ->once()
            ->andReturn([
                'ResourceCategories' => [
                    [
                        'Id' => 'cat-single',
                        'Name' => 'Single Room',
                        'NormalBedCount' => 1,
                        'ExtraBedCount' => 0,
                        'Type' => 'Room',
                    ],
                    [
                        'Id' => 'cat-double',
                        'Name' => 'Double Room',
                        'NormalBedCount' => 2,
                        'ExtraBedCount' => 1,
                        'Type' => 'Room',
                    ],
                ],
            ]);

        $mockClient->shouldReceive('getRates')
            ->once()
            ->andReturn([
                'Rates' => [
                    [
                        'Id' => 'rate-1',
                        'IsActive' => true,
                        'IsPublic' => true,
                    ],
                ],
            ]);

        $mockClient->shouldReceive('getRatePricing')
            ->once()
            ->andReturn([
                'Currency' => 'EUR',
                'BaseAmountPrices' => [['GrossValue' => 80]],
                'CategoryPrices' => [
                    [
                        'CategoryId' => 'cat-double',
                        'AmountPrices' => [['GrossValue' => 120]],
                    ],
                ],
            ]);

        $service = new MewsAvailabilityService($mockClient);

        // Request for 2 adults should exclude single rooms
        $result = $service->getAvailability('service-1', '2026-06-01', '2026-06-02', 2);

        $roomDescriptions = array_column($result['rooms'], 'room_description');
        $this->assertContains('Double Room', $roomDescriptions);
        $this->assertNotContains('Single Room', $roomDescriptions);
    }

    public function test_returns_empty_rooms_when_none_available(): void
    {
        $mockClient = Mockery::mock(MewsApiClient::class);

        $mockClient->shouldReceive('getServiceAvailability')
            ->once()
            ->andReturn([
                'CategoryAvailabilities' => [
                    [
                        'CategoryId' => 'cat-1',
                        'Availabilities' => [0, 0],
                    ],
                ],
                'TimeUnitStartsUtc' => [
                    '2026-06-01T00:00:00Z',
                    '2026-06-02T00:00:00Z',
                ],
            ]);

        $mockClient->shouldReceive('getResources')
            ->once()
            ->andReturn([
                'ResourceCategories' => [
                    [
                        'Id' => 'cat-1',
                        'Name' => 'Standard Room',
                        'NormalBedCount' => 2,
                        'ExtraBedCount' => 0,
                        'Type' => 'Room',
                    ],
                ],
            ]);

        $mockClient->shouldReceive('getRates')
            ->once()
            ->andReturn([
                'Rates' => [
                    ['Id' => 'rate-1', 'IsActive' => true, 'IsPublic' => true],
                ],
            ]);

        $service = new MewsAvailabilityService($mockClient);

        $result = $service->getAvailability('service-1', '2026-06-01', '2026-06-03', 2);

        $this->assertEmpty($result['rooms']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
