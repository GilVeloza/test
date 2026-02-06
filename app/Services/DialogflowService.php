<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Dialogflow service for detecting intents from user messages.
 *
 * This implementation uses the Dialogflow REST API (v2) with a service account.
 * For production, consider using the official Google Cloud PHP client.
 */
class DialogflowService
{
    protected string $projectId;
    protected string $languageCode;
    protected ?string $credentialsPath;

    public function __construct()
    {
        $this->projectId = config('dialogflow.project_id', '');
        $this->languageCode = config('dialogflow.language_code', 'en');
        $this->credentialsPath = config('dialogflow.credentials_path');
    }

    /**
     * Detect intent from a user message using Dialogflow.
     *
     * @param  string  $message    The user's text message
     * @param  string  $sessionId  A unique session identifier
     * @return array   Contains 'intent' and 'parameters'
     */
    public function detectIntent(string $message, string $sessionId): array
    {
        // If Dialogflow is not configured, use the built-in NLP fallback
        if (empty($this->projectId) || empty($this->credentialsPath)) {
            Log::info('Dialogflow not configured, using built-in intent detection');

            return $this->fallbackIntentDetection($message);
        }

        try {
            $accessToken = $this->getAccessToken();

            $url = sprintf(
                'https://dialogflow.googleapis.com/v2/projects/%s/agent/sessions/%s:detectIntent',
                $this->projectId,
                $sessionId
            );

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, [
                    'queryInput' => [
                        'text' => [
                            'text' => $message,
                            'languageCode' => $this->languageCode,
                        ],
                    ],
                ]);

            if ($response->failed()) {
                Log::error('Dialogflow API error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return $this->fallbackIntentDetection($message);
            }

            $data = $response->json();
            $queryResult = $data['queryResult'] ?? [];

            return [
                'intent' => $queryResult['intent']['displayName'] ?? 'Unknown',
                'parameters' => $queryResult['parameters'] ?? [],
                'fulfillment_text' => $queryResult['fulfillmentText'] ?? '',
                'confidence' => $queryResult['intentDetectionConfidence'] ?? 0,
            ];
        } catch (\Exception $e) {
            Log::error('Dialogflow detection failed', [
                'message' => $e->getMessage(),
            ]);

            return $this->fallbackIntentDetection($message);
        }
    }

    /**
     * Built-in fallback intent detection using regex patterns.
     * This handles the CheckAvailability intent without Dialogflow.
     */
    protected function fallbackIntentDetection(string $message): array
    {
        $message = strtolower($message);

        // Check if the message is about availability
        $availabilityKeywords = [
            'available', 'availability', 'rooms', 'book', 'reserve',
            'check in', 'check-in', 'checkin', 'stay', 'night',
            'accommodation', 'hotel', 'vacancy', 'vacancies',
        ];

        $isAvailabilityIntent = false;
        foreach ($availabilityKeywords as $keyword) {
            if (str_contains($message, $keyword)) {
                $isAvailabilityIntent = true;
                break;
            }
        }

        if (! $isAvailabilityIntent) {
            return [
                'intent' => 'Unknown',
                'parameters' => [],
                'fulfillment_text' => '',
                'confidence' => 0,
            ];
        }

        $parameters = [];

        // Extract dates (various formats)
        $datePatterns = [
            // "from June 1 to June 3" or "from 1 June to 3 June"
            '/from\s+(\w+\s+\d{1,2})\s+to\s+(\w+\s+\d{1,2})/i',
            // "June 1 to June 3"
            '/(\w+\s+\d{1,2})\s+to\s+(\w+\s+\d{1,2})/i',
            // "2026-06-01 to 2026-06-03"
            '/(\d{4}-\d{2}-\d{2})\s+to\s+(\d{4}-\d{2}-\d{2})/i',
            // "from 2026-06-01 to 2026-06-03"
            '/from\s+(\d{4}-\d{2}-\d{2})\s+to\s+(\d{4}-\d{2}-\d{2})/i',
        ];

        foreach ($datePatterns as $pattern) {
            if (preg_match($pattern, $message, $matches)) {
                try {
                    $checkIn = \Carbon\Carbon::parse($matches[1]);
                    $checkOut = \Carbon\Carbon::parse($matches[2]);

                    // If year is in the past, assume next occurrence
                    if ($checkIn->isPast()) {
                        $checkIn->addYear();
                        $checkOut->addYear();
                    }

                    $parameters['check_in'] = $checkIn->format('Y-m-d');
                    $parameters['check_out'] = $checkOut->format('Y-m-d');
                    break;
                } catch (\Exception $e) {
                    // Continue to next pattern
                }
            }
        }

        // Extract number of adults
        $adultsPatterns = [
            '/(\d+)\s+adult/i',
            '/for\s+(\d+)\s+(?:people|persons|guests|pax)/i',
            '/(\d+)\s+(?:people|persons|guests|pax)/i',
        ];

        foreach ($adultsPatterns as $pattern) {
            if (preg_match($pattern, $message, $matches)) {
                $parameters['adults'] = (int) $matches[1];
                break;
            }
        }

        // Handle "tomorrow" / "next weekend" etc.
        if (empty($parameters['check_in'])) {
            if (str_contains($message, 'tomorrow')) {
                $parameters['check_in'] = \Carbon\Carbon::tomorrow()->format('Y-m-d');
                if (empty($parameters['check_out'])) {
                    $parameters['check_out'] = \Carbon\Carbon::tomorrow()->addDay()->format('Y-m-d');
                }
            } elseif (str_contains($message, 'tonight') || str_contains($message, 'today')) {
                $parameters['check_in'] = \Carbon\Carbon::today()->format('Y-m-d');
                if (empty($parameters['check_out'])) {
                    $parameters['check_out'] = \Carbon\Carbon::tomorrow()->format('Y-m-d');
                }
            }
        }

        // Handle "one night" / "two nights" / "X nights"
        if (! empty($parameters['check_in']) && empty($parameters['check_out'])) {
            $nightsPatterns = [
                '/(\d+)\s+night/i',
                '/one\s+night/i',
                '/two\s+night/i',
                '/three\s+night/i',
            ];

            $nights = 1; // default
            foreach ($nightsPatterns as $pattern) {
                if (preg_match($pattern, $message, $matches)) {
                    if (isset($matches[1])) {
                        $nights = (int) $matches[1];
                    } elseif (str_contains($matches[0], 'one')) {
                        $nights = 1;
                    } elseif (str_contains($matches[0], 'two')) {
                        $nights = 2;
                    } elseif (str_contains($matches[0], 'three')) {
                        $nights = 3;
                    }
                    break;
                }
            }

            $parameters['check_out'] = \Carbon\Carbon::parse($parameters['check_in'])
                ->addDays($nights)
                ->format('Y-m-d');
        }

        // Default adults if not specified
        if (empty($parameters['adults'])) {
            $parameters['adults'] = 2;
        }

        return [
            'intent' => 'CheckAvailability',
            'parameters' => $parameters,
            'fulfillment_text' => '',
            'confidence' => 0.85,
        ];
    }

    /**
     * Get an access token from the service account credentials.
     */
    protected function getAccessToken(): string
    {
        if (! $this->credentialsPath || ! file_exists($this->credentialsPath)) {
            throw new \RuntimeException('Dialogflow credentials file not found.');
        }

        $credentials = json_decode(file_get_contents($this->credentialsPath), true);

        $now = time();
        $header = base64_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = base64_encode(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/dialogflow',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signature = '';
        openssl_sign(
            "{$header}.{$claim}",
            $signature,
            $credentials['private_key'],
            OPENSSL_ALGO_SHA256
        );
        $signature = base64_encode($signature);

        $jwt = "{$header}.{$claim}.{$signature}";

        $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        if ($response->failed()) {
            throw new \RuntimeException('Failed to get Dialogflow access token.');
        }

        return $response->json('access_token');
    }
}
