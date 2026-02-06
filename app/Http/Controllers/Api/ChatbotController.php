<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatbotRequest;
use App\Services\ChatbotResponseFormatter;
use App\Services\DialogflowService;
use App\Services\MewsAvailabilityService;
use Illuminate\Support\Str;

class ChatbotController extends Controller
{
    public function __construct(
        protected DialogflowService $dialogflowService,
        protected MewsAvailabilityService $availabilityService,
        protected ChatbotResponseFormatter $formatter
    ) {}

    /**
     * POST /api/chatbot/message
     *
     * Process a user message through Dialogflow and return availability info.
     */
    public function __invoke(ChatbotRequest $request)
    {
        $message = $request->validated('message');
        $sessionId = $request->validated('session_id') ?? Str::uuid()->toString();
        $propertyId = $request->validated('property_id') ?? config('dialogflow.default_property_id');

        // 1. Send message to Dialogflow for intent detection
        $intentResult = $this->dialogflowService->detectIntent($message, $sessionId);

        $intent = $intentResult['intent'] ?? 'Unknown';
        $parameters = $intentResult['parameters'] ?? [];

        // 2. Handle the detected intent
        if ($intent === 'CheckAvailability') {
            return $this->handleCheckAvailability($parameters, $propertyId, $sessionId);
        }

        // Unknown intent
        return response()->json([
            'session_id' => $sessionId,
            'intent' => $intent,
            'text' => 'I can help you check room availability. Just tell me your check-in date, check-out date, and the number of adults!',
            'carousel' => null,
        ]);
    }

    /**
     * Handle the CheckAvailability intent.
     */
    protected function handleCheckAvailability(array $parameters, string $propertyId, string $sessionId)
    {
        // Validate required parameters
        $missing = [];

        if (empty($parameters['check_in'])) {
            $missing[] = 'check_in';
        }
        if (empty($parameters['check_out'])) {
            $missing[] = 'check_out';
        }
        if (empty($parameters['adults'])) {
            $missing[] = 'adults';
        }

        if (! empty($missing)) {
            return response()->json([
                'session_id' => $sessionId,
                'intent' => 'CheckAvailability',
                'text' => $this->formatter->formatMissingParametersResponse($missing),
                'carousel' => null,
                'missing_parameters' => $missing,
            ]);
        }

        // 3. Call the Mews Availability endpoint
        try {
            $availabilityResult = $this->availabilityService->getAvailability(
                $propertyId,
                $parameters['check_in'],
                $parameters['check_out'],
                (int) $parameters['adults']
            );

            // 4. Format the response
            $textResponse = $this->formatter->formatTextResponse($availabilityResult);
            $carouselResponse = $this->formatter->formatCarouselResponse($availabilityResult);

            return response()->json([
                'session_id' => $sessionId,
                'intent' => 'CheckAvailability',
                'text' => $textResponse,
                'carousel' => $carouselResponse,
                'availability' => $availabilityResult,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'session_id' => $sessionId,
                'intent' => 'CheckAvailability',
                'text' => 'I\'m sorry, I encountered an issue while checking availability. Please try again later.',
                'carousel' => null,
                'error' => $e->getMessage(),
            ], 502);
        }
    }
}
