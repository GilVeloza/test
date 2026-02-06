<?php

namespace App\Services;

use App\Exceptions\MewsApiException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MewsApiClient
{
    protected string $baseUrl;
    protected string $clientToken;
    protected string $accessToken;
    protected string $clientName;
    protected int $timeout;

    public function __construct()
    {
        $this->baseUrl = config('mews.api_url');
        $this->clientToken = config('mews.client_token');
        $this->accessToken = config('mews.access_token');
        $this->clientName = config('mews.client_name');
        $this->timeout = config('mews.timeout', 30);
    }

    /**
     * Send a POST request to the Mews Connector API.
     *
     * @throws MewsApiException
     */
    public function post(string $endpoint, array $data = []): array
    {
        $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');

        $payload = array_merge([
            'ClientToken' => $this->clientToken,
            'AccessToken' => $this->accessToken,
            'Client' => $this->clientName,
        ], $data);

        try {
            $response = Http::timeout($this->timeout)
                ->retry(
                    config('mews.retry_times', 3),
                    config('mews.retry_sleep', 500),
                    function (\Exception $exception) {
                        // Only retry on connection failures or 5xx errors, not 429
                        if ($exception instanceof RequestException) {
                            $status = $exception->response->status();
                            return $status >= 500 && $status !== 429;
                        }
                        return $exception instanceof \Illuminate\Http\Client\ConnectionException;
                    }
                )
                ->post($url, $payload);

            if ($response->status() === 429) {
                throw new MewsApiException(
                    'Mews API rate limit exceeded. Please try again later.',
                    429
                );
            }

            if ($response->failed()) {
                $body = $response->json();
                $message = $body['Message'] ?? 'Unknown Mews API error';
                $details = $body['Details'] ?? null;

                Log::error('Mews API error', [
                    'endpoint' => $endpoint,
                    'status' => $response->status(),
                    'message' => $message,
                    'details' => $details,
                ]);

                throw new MewsApiException(
                    "Mews API error: {$message}",
                    502,
                    $details ? ['mews_details' => $details] : null
                );
            }

            return $response->json();
        } catch (MewsApiException $e) {
            throw $e;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('Mews API connection error', [
                'endpoint' => $endpoint,
                'message' => $e->getMessage(),
            ]);

            throw new MewsApiException(
                'Unable to connect to the Mews API. Please try again later.',
                502,
                null,
                $e
            );
        } catch (\Exception $e) {
            Log::error('Mews API unexpected error', [
                'endpoint' => $endpoint,
                'message' => $e->getMessage(),
            ]);

            throw new MewsApiException(
                'An unexpected error occurred communicating with the Mews API.',
                502,
                null,
                $e
            );
        }
    }

    /**
     * Get the configuration (enterprise info).
     */
    public function getConfiguration(): array
    {
        return $this->post('api/connector/v1/configuration/get');
    }

    /**
     * Get all services offered by the enterprise.
     */
    public function getServices(): array
    {
        return $this->post('api/connector/v1/services/getAll', [
            'Limitation' => ['Count' => 100],
        ]);
    }

    /**
     * Get service availability for a date range.
     */
    public function getServiceAvailability(string $serviceId, string $firstTimeUnitStartUtc, string $lastTimeUnitStartUtc): array
    {
        return $this->post('api/connector/v1/services/getAvailability', [
            'ServiceId' => $serviceId,
            'FirstTimeUnitStartUtc' => $firstTimeUnitStartUtc,
            'LastTimeUnitStartUtc' => $lastTimeUnitStartUtc,
        ]);
    }

    /**
     * Get all resources (rooms) with categories.
     */
    public function getResources(array $filters = []): array
    {
        return $this->post('api/connector/v1/resources/getAll', array_merge([
            'Extent' => [
                'Resources' => true,
                'ResourceCategories' => true,
                'ResourceCategoryAssignments' => true,
                'Inactive' => false,
            ],
            'Limitation' => ['Count' => 1000],
        ], $filters));
    }

    /**
     * Get all rates.
     */
    public function getRates(string $serviceId): array
    {
        return $this->post('api/connector/v1/rates/getAll', [
            'ServiceIds' => [$serviceId],
            'Extent' => [
                'Rates' => true,
                'RateGroups' => false,
            ],
            'ActivityStates' => ['Active'],
            'Limitation' => ['Count' => 100],
        ]);
    }

    /**
     * Get rate pricing for a specific rate and time interval.
     */
    public function getRatePricing(string $rateId, string $firstTimeUnitStartUtc, string $lastTimeUnitStartUtc): array
    {
        return $this->post('api/connector/v1/rates/getPricing', [
            'RateId' => $rateId,
            'FirstTimeUnitStartUtc' => $firstTimeUnitStartUtc,
            'LastTimeUnitStartUtc' => $lastTimeUnitStartUtc,
        ]);
    }

    /**
     * Get all reservations filtered by parameters.
     */
    public function getReservations(array $filters = []): array
    {
        return $this->post('api/connector/v1/reservations/getAll', array_merge([
            'Limitation' => ['Count' => 100],
        ], $filters));
    }

    /**
     * Get all reservations (legacy endpoint with extent support).
     */
    public function getReservationsWithExtent(array $filters = []): array
    {
        return $this->post('api/connector/v1/reservations/getAll', array_merge([
            'Extent' => [
                'Reservations' => true,
                'Customers' => true,
                'Resources' => true,
                'ResourceCategories' => true,
                'ResourceCategoryAssignments' => true,
            ],
            'Limitation' => ['Cursor' => null, 'Count' => 100],
        ], $filters));
    }

    /**
     * Get customers by IDs.
     */
    public function getCustomers(array $customerIds): array
    {
        return $this->post('api/connector/v1/customers/getAll', [
            'CustomerIds' => $customerIds,
            'Limitation' => ['Count' => 100],
        ]);
    }
}
