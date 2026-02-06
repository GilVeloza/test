<?php

namespace App\Services;

use App\Exceptions\MewsApiException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class MewsAvailabilityService
{
    public function __construct(
        protected MewsApiClient $client
    ) {}

    /**
     * Get room availability and pricing for the given parameters.
     *
     * @param  string  $propertyId  (maps to ServiceId in Mews)
     * @param  string  $checkIn     YYYY-MM-DD
     * @param  string  $checkOut    YYYY-MM-DD
     * @param  int     $adults
     * @return array
     *
     * @throws MewsApiException
     */
    public function getAvailability(string $propertyId, string $checkIn, string $checkOut, int $adults): array
    {
        $checkInDate = Carbon::parse($checkIn);
        $checkOutDate = Carbon::parse($checkOut);
        $nights = $checkInDate->diffInDays($checkOutDate);

        // Mews expects UTC timestamps at the start of the day boundary
        // For a "Day" time unit, we use 00:00 UTC (adjust if timezone differs)
        $firstTimeUnitStartUtc = $checkInDate->format('Y-m-d\TH:i:s\Z');
        $lastTimeUnitStartUtc = $checkOutDate->subDay()->format('Y-m-d\TH:i:s\Z');

        // 1. Get service availability (number of available rooms per category)
        $availability = $this->client->getServiceAvailability(
            $propertyId,
            $firstTimeUnitStartUtc,
            $lastTimeUnitStartUtc
        );

        // 2. Get resource categories (room types) with their details
        $resources = $this->client->getResources();

        // 3. Get rates for pricing
        $rates = $this->client->getRates($propertyId);

        // Build category map
        $categories = $this->buildCategoryMap($resources);

        // Determine which categories are available for all nights
        $availableCategories = $this->filterAvailableCategories(
            $availability,
            $categories,
            $adults,
            (int) $nights
        );

        // 4. Get pricing for available categories
        $rooms = [];
        if (! empty($availableCategories) && ! empty($rates['Rates'] ?? [])) {
            $rooms = $this->getPricingForCategories(
                $rates,
                $availableCategories,
                $firstTimeUnitStartUtc,
                $lastTimeUnitStartUtc,
                (int) $nights
            );
        }

        return [
            'property_id' => $propertyId,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'nights' => (int) $nights,
            'adults' => $adults,
            'currency' => $rooms[0]['currency'] ?? $this->getDefaultCurrency(),
            'rooms' => $rooms,
        ];
    }

    /**
     * Build a map of resource categories with their capacities.
     */
    protected function buildCategoryMap(array $resources): array
    {
        $categories = [];

        if (isset($resources['ResourceCategories'])) {
            foreach ($resources['ResourceCategories'] as $category) {
                $categories[$category['Id']] = [
                    'id' => $category['Id'],
                    'name' => $category['Name'] ?? $category['Names']['en-US'] ?? 'Unknown',
                    'description' => $category['Description'] ?? $category['Names']['en-US'] ?? $category['Name'] ?? 'Room',
                    'normal_bed_count' => $category['NormalBedCount'] ?? 2,
                    'extra_bed_count' => $category['ExtraBedCount'] ?? 0,
                    'capacity' => ($category['NormalBedCount'] ?? 2) + ($category['ExtraBedCount'] ?? 0),
                    'type' => $category['Type'] ?? 'Room',
                ];
            }
        }

        return $categories;
    }

    /**
     * Filter categories that are available for all nights and support the requested adults.
     */
    protected function filterAvailableCategories(array $availability, array $categories, int $adults, int $nights): array
    {
        $availableCategories = [];

        $categoryAvailabilities = $availability['CategoryAvailabilities'] ?? [];

        foreach ($categoryAvailabilities as $catAvail) {
            $categoryId = $catAvail['CategoryId'];
            $availabilities = $catAvail['Availabilities'] ?? [];

            if (! isset($categories[$categoryId])) {
                continue;
            }

            $category = $categories[$categoryId];

            // Check if the category supports the requested number of adults
            if ($category['capacity'] < $adults) {
                continue;
            }

            // Check if rooms are available for ALL nights in the range
            if (count($availabilities) < $nights) {
                continue;
            }

            $allNightsAvailable = true;
            $minAvailability = PHP_INT_MAX;

            for ($i = 0; $i < $nights; $i++) {
                if (! isset($availabilities[$i]) || $availabilities[$i] <= 0) {
                    $allNightsAvailable = false;
                    break;
                }
                $minAvailability = min($minAvailability, $availabilities[$i]);
            }

            if ($allNightsAvailable) {
                $availableCategories[$categoryId] = array_merge($category, [
                    'available_count' => $minAvailability,
                ]);
            }
        }

        return $availableCategories;
    }

    /**
     * Get pricing for the available categories.
     */
    protected function getPricingForCategories(
        array $rates,
        array $availableCategories,
        string $firstTimeUnitStartUtc,
        string $lastTimeUnitStartUtc,
        int $nights
    ): array {
        $rooms = [];

        // Find the first active public rate
        $activeRate = null;
        foreach ($rates['Rates'] ?? [] as $rate) {
            if (($rate['IsActive'] ?? false) && ($rate['IsPublic'] ?? false)) {
                $activeRate = $rate;
                break;
            }
        }

        if (! $activeRate) {
            // Fallback: use any active rate
            foreach ($rates['Rates'] ?? [] as $rate) {
                if ($rate['IsActive'] ?? false) {
                    $activeRate = $rate;
                    break;
                }
            }
        }

        if (! $activeRate) {
            Log::warning('No active rates found for pricing');

            return $rooms;
        }

        try {
            $pricing = $this->client->getRatePricing(
                $activeRate['Id'],
                $firstTimeUnitStartUtc,
                $lastTimeUnitStartUtc
            );

            $currency = $pricing['Currency'] ?? 'EUR';
            $categoryPrices = $pricing['CategoryPrices'] ?? [];
            $baseAmountPrices = $pricing['BaseAmountPrices'] ?? [];

            foreach ($availableCategories as $categoryId => $category) {
                $totalPrice = $this->calculateTotalPrice(
                    $categoryId,
                    $categoryPrices,
                    $baseAmountPrices,
                    $nights
                );

                if ($totalPrice !== null) {
                    $rooms[] = [
                        'room_description' => $category['name'],
                        'price' => round($totalPrice, 2),
                        'currency' => $currency,
                    ];
                }
            }
        } catch (MewsApiException $e) {
            Log::error('Failed to get rate pricing', [
                'rate_id' => $activeRate['Id'],
                'error' => $e->getMessage(),
            ]);
        }

        return $rooms;
    }

    /**
     * Calculate the total price for a category over the stay.
     */
    protected function calculateTotalPrice(
        string $categoryId,
        array $categoryPrices,
        array $baseAmountPrices,
        int $nights
    ): ?float {
        // First, look for category-specific pricing
        foreach ($categoryPrices as $catPrice) {
            if ($catPrice['CategoryId'] === $categoryId) {
                $amountPrices = $catPrice['AmountPrices'] ?? [];
                $total = 0.0;

                for ($i = 0; $i < $nights; $i++) {
                    if (isset($amountPrices[$i])) {
                        $total += (float) ($amountPrices[$i]['GrossValue'] ?? $amountPrices[$i]['NetValue'] ?? 0);
                    } elseif (! empty($amountPrices)) {
                        // Use last known price
                        $lastPrice = end($amountPrices);
                        $total += (float) ($lastPrice['GrossValue'] ?? $lastPrice['NetValue'] ?? 0);
                    }
                }

                return $total > 0 ? $total : null;
            }
        }

        // Fallback: use base amount prices
        if (! empty($baseAmountPrices)) {
            $total = 0.0;

            for ($i = 0; $i < $nights; $i++) {
                if (isset($baseAmountPrices[$i])) {
                    $total += (float) ($baseAmountPrices[$i]['GrossValue'] ?? $baseAmountPrices[$i]['NetValue'] ?? 0);
                } elseif (! empty($baseAmountPrices)) {
                    $lastPrice = end($baseAmountPrices);
                    $total += (float) ($lastPrice['GrossValue'] ?? $lastPrice['NetValue'] ?? 0);
                }
            }

            return $total > 0 ? $total : null;
        }

        return null;
    }

    /**
     * Get the default currency from the enterprise configuration.
     */
    protected function getDefaultCurrency(): string
    {
        try {
            $config = $this->client->getConfiguration();
            $currencies = $config['Enterprise']['Currencies'] ?? [];

            foreach ($currencies as $currency) {
                if ($currency['IsDefault'] ?? false) {
                    return $currency['Currency'];
                }
            }

            return 'EUR';
        } catch (\Exception $e) {
            return 'EUR';
        }
    }
}
