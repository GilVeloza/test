<?php

namespace Tests\Unit;

use App\Services\ChatbotResponseFormatter;
use Tests\TestCase;

class ChatbotResponseFormatterTest extends TestCase
{
    protected ChatbotResponseFormatter $formatter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->formatter = new ChatbotResponseFormatter();
    }

    public function test_format_text_response_with_rooms(): void
    {
        $result = [
            'property_id' => 'test',
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
            'nights' => 2,
            'adults' => 2,
            'currency' => 'EUR',
            'rooms' => [
                ['room_description' => 'Standard Double Room', 'price' => 180.00, 'currency' => 'EUR'],
                ['room_description' => 'Superior Double Room', 'price' => 220.00, 'currency' => 'EUR'],
            ],
        ];

        $text = $this->formatter->formatTextResponse($result);

        $this->assertStringContainsString('2 room(s) available', $text);
        $this->assertStringContainsString('Standard Double Room', $text);
        $this->assertStringContainsString('Superior Double Room', $text);
        $this->assertStringContainsString('€180.00', $text);
        $this->assertStringContainsString('€220.00', $text);
    }

    public function test_format_text_response_with_no_rooms(): void
    {
        $result = [
            'check_in' => '2026-06-01',
            'check_out' => '2026-06-03',
            'nights' => 2,
            'adults' => 2,
            'currency' => 'EUR',
            'rooms' => [],
        ];

        $text = $this->formatter->formatTextResponse($result);

        $this->assertStringContainsString('Sorry', $text);
        $this->assertStringContainsString("couldn't find", $text);
    }

    public function test_format_carousel_response(): void
    {
        $result = [
            'rooms' => [
                ['room_description' => 'Standard Double Room', 'price' => 180.00, 'currency' => 'EUR'],
                ['room_description' => 'Superior Double Room', 'price' => 220.00, 'currency' => 'GBP'],
            ],
        ];

        $carousel = $this->formatter->formatCarouselResponse($result);

        $this->assertNotNull($carousel);
        $this->assertEquals('carousel', $carousel['type']);
        $this->assertCount(2, $carousel['items']);
        $this->assertEquals('Standard Double Room', $carousel['items'][0]['title']);
        $this->assertStringContainsString('€180.00', $carousel['items'][0]['subtitle']);
        $this->assertEquals('Superior Double Room', $carousel['items'][1]['title']);
        $this->assertStringContainsString('£220.00', $carousel['items'][1]['subtitle']);
    }

    public function test_format_carousel_returns_null_for_no_rooms(): void
    {
        $result = ['rooms' => []];

        $carousel = $this->formatter->formatCarouselResponse($result);

        $this->assertNull($carousel);
    }

    public function test_format_missing_parameters_response(): void
    {
        $text = $this->formatter->formatMissingParametersResponse(['check_in', 'check_out']);

        $this->assertStringContainsString('Check-in date', $text);
        $this->assertStringContainsString('Check-out date', $text);
    }
}
