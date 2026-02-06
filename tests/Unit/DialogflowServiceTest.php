<?php

namespace Tests\Unit;

use App\Services\DialogflowService;
use Tests\TestCase;

class DialogflowServiceTest extends TestCase
{
    protected DialogflowService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new DialogflowService();
    }

    public function test_fallback_detects_availability_intent(): void
    {
        $result = $this->service->detectIntent(
            'Do you have rooms from June 1 to June 3 for 2 adults?',
            'test-session'
        );

        $this->assertEquals('CheckAvailability', $result['intent']);
        $this->assertEquals(2, $result['parameters']['adults']);
    }

    public function test_fallback_detects_date_range(): void
    {
        $result = $this->service->detectIntent(
            'Check availability from 2026-06-01 to 2026-06-05 for 3 adults',
            'test-session'
        );

        $this->assertEquals('CheckAvailability', $result['intent']);
        $this->assertEquals('2026-06-01', $result['parameters']['check_in']);
        $this->assertEquals('2026-06-05', $result['parameters']['check_out']);
        $this->assertEquals(3, $result['parameters']['adults']);
    }

    public function test_fallback_handles_unknown_intent(): void
    {
        $result = $this->service->detectIntent(
            'What is the capital of Portugal?',
            'test-session'
        );

        $this->assertEquals('Unknown', $result['intent']);
    }

    public function test_fallback_defaults_adults_to_two(): void
    {
        $result = $this->service->detectIntent(
            'Any rooms available from June 1 to June 3?',
            'test-session'
        );

        $this->assertEquals('CheckAvailability', $result['intent']);
        $this->assertEquals(2, $result['parameters']['adults']);
    }

    public function test_fallback_handles_people_keyword(): void
    {
        $result = $this->service->detectIntent(
            'I need rooms for 4 people',
            'test-session'
        );

        $this->assertEquals('CheckAvailability', $result['intent']);
        $this->assertEquals(4, $result['parameters']['adults']);
    }
}
