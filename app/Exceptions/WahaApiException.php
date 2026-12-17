<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class WahaApiException extends RuntimeException
{
    public function __construct(
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
        public readonly ?int $httpStatus = null,
        public readonly ?string $responseReason = null,
        public readonly bool $safeToRetry = false,
        public readonly bool $deliveryUnknown = false,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return array<string, bool|int|string>
     */
    public function deliveryError(): array
    {
        $error = [
            'title' => $this->getMessage(),
            'safe_to_retry' => $this->safeToRetry,
            'delivery_unknown' => $this->deliveryUnknown,
        ];

        if ($this->httpStatus !== null) {
            $error['http_status'] = $this->httpStatus;
        }

        if ($this->responseReason !== null) {
            $error['response_reason'] = $this->responseReason;
        }

        return $error;
    }
}
