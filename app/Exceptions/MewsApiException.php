<?php

namespace App\Exceptions;

use Exception;

class MewsApiException extends Exception
{
    protected int $statusCode;
    protected ?array $mewsErrors;

    public function __construct(
        string $message = 'An error occurred communicating with the Mews API',
        int $statusCode = 502,
        ?array $mewsErrors = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode, $previous);
        $this->statusCode = $statusCode;
        $this->mewsErrors = $mewsErrors;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getMewsErrors(): ?array
    {
        return $this->mewsErrors;
    }

    public function render()
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => $this->mewsErrors,
        ], $this->statusCode);
    }
}
