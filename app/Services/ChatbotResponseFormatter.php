<?php

namespace App\Services;

use Carbon\Carbon;

class ChatbotResponseFormatter
{
    /**
     * Format the availability result into a friendly chatbot text response.
     */
    public function formatTextResponse(array $availabilityResult): string
    {
        $rooms = $availabilityResult['rooms'] ?? [];
        $checkIn = $availabilityResult['check_in'] ?? '';
        $checkOut = $availabilityResult['check_out'] ?? '';
        $nights = $availabilityResult['nights'] ?? 0;
        $adults = $availabilityResult['adults'] ?? 0;

        $checkInFormatted = $this->formatDateForDisplay($checkIn);
        $checkOutFormatted = $this->formatDateForDisplay($checkOut);

        if (empty($rooms)) {
            return "Sorry, I couldn't find any available rooms from {$checkInFormatted} to {$checkOutFormatted} for {$adults} adult(s). " .
                   'Would you like to try different dates?';
        }

        $roomCount = count($rooms);
        $nightLabel = $nights === 1 ? 'night' : 'nights';
        $adultLabel = $adults === 1 ? 'adult' : 'adults';

        $text = "Yes! We have {$roomCount} room(s) available from {$checkInFormatted} to {$checkOutFormatted} " .
                "({$nights} {$nightLabel}) for {$adults} {$adultLabel}:\n\n";

        foreach ($rooms as $room) {
            $currency = $this->getCurrencySymbol($room['currency'] ?? 'EUR');
            $price = number_format($room['price'], 2);
            $text .= "• {$room['room_description']} – {$currency}{$price}\n";
        }

        $text .= "\nWould you like to make a reservation?";

        return $text;
    }

    /**
     * Format the availability result into a carousel response.
     */
    public function formatCarouselResponse(array $availabilityResult): ?array
    {
        $rooms = $availabilityResult['rooms'] ?? [];

        if (empty($rooms)) {
            return null;
        }

        $items = [];
        foreach ($rooms as $room) {
            $currency = $this->getCurrencySymbol($room['currency'] ?? 'EUR');
            $price = number_format($room['price'], 2);

            $items[] = [
                'title' => $room['room_description'],
                'subtitle' => "{$currency}{$price} for your stay",
            ];
        }

        return [
            'type' => 'carousel',
            'items' => $items,
        ];
    }

    /**
     * Format a missing parameters response.
     */
    public function formatMissingParametersResponse(array $missing): string
    {
        $text = "I'd love to help you check availability! Could you please provide:\n\n";

        foreach ($missing as $param) {
            $text .= match ($param) {
                'check_in' => "• Check-in date (e.g., June 1, 2026)\n",
                'check_out' => "• Check-out date (e.g., June 3, 2026)\n",
                'adults' => "• Number of adults\n",
                default => "• {$param}\n",
            };
        }

        return $text;
    }

    /**
     * Format a date string for display.
     */
    protected function formatDateForDisplay(string $date): string
    {
        try {
            return Carbon::parse($date)->format('F j, Y');
        } catch (\Exception $e) {
            return $date;
        }
    }

    /**
     * Get currency symbol from currency code.
     */
    protected function getCurrencySymbol(string $currencyCode): string
    {
        return match ($currencyCode) {
            'EUR' => '€',
            'GBP' => '£',
            'USD' => '$',
            'CZK' => 'Kč',
            default => $currencyCode . ' ',
        };
    }
}
