<?php

namespace App\Services;

use App\Exceptions\MewsApiException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class MewsReservationService
{
    public function __construct(
        protected MewsApiClient $client
    ) {}

    /**
     * Get reservations filtered by check-in date, check-out date, and status.
     *
     * @param  string      $propertyId  (maps to ServiceId in Mews)
     * @param  string      $checkIn     YYYY-MM-DD
     * @param  string|null $checkOut    YYYY-MM-DD (optional)
     * @param  string|null $status      Reservation status filter (optional)
     * @return array
     *
     * @throws MewsApiException
     */
    public function getReservations(string $propertyId, string $checkIn, ?string $checkOut = null, ?string $status = null): array
    {
        $checkInDate = Carbon::parse($checkIn);

        // Build the time filter using ScheduledStartUtc (check-in date range)
        $filters = [
            'ServiceIds' => [$propertyId],
        ];

        // Filter by check-in (ScheduledStartUtc) - use a 1-day window
        $filters['ScheduledStartUtc'] = [
            'StartUtc' => $checkInDate->copy()->startOfDay()->toIso8601String(),
            'EndUtc' => $checkInDate->copy()->endOfDay()->toIso8601String(),
        ];

        // If check_out is provided, also filter by ScheduledEndUtc
        if ($checkOut) {
            $checkOutDate = Carbon::parse($checkOut);
            $filters['ScheduledEndUtc'] = [
                'StartUtc' => $checkOutDate->copy()->startOfDay()->toIso8601String(),
                'EndUtc' => $checkOutDate->copy()->endOfDay()->toIso8601String(),
            ];
        }

        // Filter by state
        if ($status) {
            $mewsState = $this->mapStatusToMewsState($status);
            if ($mewsState) {
                $filters['States'] = [$mewsState];
            }
        }

        // Get reservations with extent data (customers, resources, etc.)
        $data = $this->client->getReservationsWithExtent($filters);

        // Get customer data for guest info
        $reservations = $data['Reservations'] ?? [];
        $customers = $data['Customers'] ?? [];
        $resources = $data['Resources'] ?? [];
        $resourceCategories = $data['ResourceCategories'] ?? [];
        $categoryAssignments = $data['ResourceCategoryAssignments'] ?? [];

        // Build lookup maps
        $customerMap = $this->buildCustomerMap($customers);
        $resourceMap = $this->buildResourceMap($resources);
        $categoryMap = $this->buildCategoryMap($resourceCategories);
        $assignmentMap = $this->buildAssignmentMap($categoryAssignments);

        // Map reservations to the expected response format
        $formattedReservations = [];
        foreach ($reservations as $reservation) {
            $formattedReservations[] = $this->formatReservation(
                $reservation,
                $customerMap,
                $resourceMap,
                $categoryMap,
                $assignmentMap
            );
        }

        $response = [
            'property_id' => $propertyId,
            'check_in' => $checkIn,
        ];

        if ($checkOut) {
            $response['check_out'] = $checkOut;
        }

        if ($status) {
            $response['status'] = $status;
        }

        $response['reservations'] = $formattedReservations;

        return $response;
    }

    /**
     * Format a single reservation to the expected response format.
     */
    protected function formatReservation(
        array $reservation,
        array $customerMap,
        array $resourceMap,
        array $categoryMap,
        array $assignmentMap
    ): array {
        $customerId = $reservation['AccountId'] ?? $reservation['CustomerId'] ?? null;
        $customer = $customerId ? ($customerMap[$customerId] ?? null) : null;

        $assignedResourceId = $reservation['AssignedResourceId'] ?? null;
        $resource = $assignedResourceId ? ($resourceMap[$assignedResourceId] ?? null) : null;

        // Find the resource category
        $requestedCategoryId = $reservation['RequestedResourceCategoryId']
            ?? $reservation['RequestedCategoryId']
            ?? null;

        $category = $requestedCategoryId ? ($categoryMap[$requestedCategoryId] ?? null) : null;

        // If no category from request, try to get it from the assigned resource
        if (! $category && $assignedResourceId && isset($assignmentMap[$assignedResourceId])) {
            $catId = $assignmentMap[$assignedResourceId];
            $category = $categoryMap[$catId] ?? null;
        }

        // Determine room state
        $roomState = $this->determineRoomState($reservation, $assignedResourceId);

        // Determine booking channel
        $bookingChannel = $this->determineBookingChannel($reservation);

        return [
            'reservation_id' => $reservation['Id'] ?? null,
            'status' => $this->mapMewsStateToStatus($reservation['State'] ?? null),
            'first_name' => $customer['FirstName'] ?? null,
            'last_name' => $customer['LastName'] ?? null,
            'email' => $customer['Email'] ?? null,
            'phone_number' => $customer['Phone'] ?? null,
            'booking_channel' => $bookingChannel,
            'room_state' => $roomState,
            'room_number' => $resource['Name'] ?? null,
            'room_type' => $category['Name'] ?? $category['Names']['en-US'] ?? null,
            'room_category' => $category['Type'] ?? null,
            'check_in' => $this->formatDate($reservation['StartUtc'] ?? $reservation['ScheduledStartUtc'] ?? null),
            'check_out' => $this->formatDate($reservation['EndUtc'] ?? $reservation['ScheduledEndUtc'] ?? null),
        ];
    }

    /**
     * Map the challenge's status values to Mews service order states.
     */
    protected function mapStatusToMewsState(string $status): ?string
    {
        $map = [
            'inquired' => 'Inquired',
            'confirmed' => 'Confirmed',
            'started' => 'Started',
            'processed' => 'Processed',
            'canceled' => 'Canceled',
            'cancelled' => 'Canceled',
            'optional' => 'Optional',
            'requested' => 'Requested',
        ];

        return $map[strtolower($status)] ?? null;
    }

    /**
     * Map Mews service order state to a human-readable status.
     */
    protected function mapMewsStateToStatus(?string $state): ?string
    {
        if (! $state) {
            return null;
        }

        $map = [
            'Inquired' => 'inquired',
            'Confirmed' => 'confirmed',
            'Started' => 'checked_in',
            'Processed' => 'checked_out',
            'Canceled' => 'canceled',
            'Optional' => 'optional',
            'Requested' => 'requested',
        ];

        return $map[$state] ?? strtolower($state);
    }

    /**
     * Determine the room state based on reservation data.
     */
    protected function determineRoomState(array $reservation, ?string $assignedResourceId): string
    {
        $state = $reservation['State'] ?? null;

        if ($state === 'Started') {
            return 'checked-in';
        }

        if ($assignedResourceId) {
            return 'assigned';
        }

        return 'unassigned';
    }

    /**
     * Determine the booking channel/origin.
     */
    protected function determineBookingChannel(array $reservation): ?string
    {
        $origin = $reservation['Origin'] ?? null;
        $commanderOrigin = $reservation['CommanderOrigin'] ?? null;

        $originMap = [
            'Distributor' => 'Mews Booking Engine',
            'ChannelManager' => 'Channel Manager',
            'Commander' => 'Mews Operations',
            'Import' => 'Import',
            'Connector' => 'Connector API',
            'Navigator' => 'Guest Services',
        ];

        if ($origin === 'Commander' && $commanderOrigin) {
            return "Mews Operations ({$commanderOrigin})";
        }

        return $originMap[$origin] ?? $origin;
    }

    /**
     * Format a UTC datetime string to a YYYY-MM-DD date.
     */
    protected function formatDate(?string $utcDate): ?string
    {
        if (! $utcDate) {
            return null;
        }

        try {
            return Carbon::parse($utcDate)->format('Y-m-d');
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Build a customer lookup map by ID.
     */
    protected function buildCustomerMap(array $customers): array
    {
        $map = [];
        foreach ($customers as $customer) {
            $map[$customer['Id']] = $customer;
        }

        return $map;
    }

    /**
     * Build a resource (room) lookup map by ID.
     */
    protected function buildResourceMap(array $resources): array
    {
        $map = [];
        foreach ($resources as $resource) {
            $map[$resource['Id']] = $resource;
        }

        return $map;
    }

    /**
     * Build a category lookup map by ID.
     */
    protected function buildCategoryMap(array $categories): array
    {
        $map = [];
        foreach ($categories as $category) {
            $map[$category['Id']] = $category;
        }

        return $map;
    }

    /**
     * Build a resource-to-category assignment map.
     */
    protected function buildAssignmentMap(array $assignments): array
    {
        $map = [];
        foreach ($assignments as $assignment) {
            if (isset($assignment['ResourceId'], $assignment['CategoryId'])) {
                $map[$assignment['ResourceId']] = $assignment['CategoryId'];
            }
        }

        return $map;
    }
}
