<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Exception;

use RuntimeException;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

class LpmException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromResponse(ResponseInterface $response): self
    {
        $status = $response->getStatusCode();

        try {
            $message = $response->toArray(false)['message'] ?? null;
        } catch (Throwable) {
            $message = null;
        }

        return new self(is_string($message) ? $message : sprintf('LPM answered %d.', $status), $status);
    }
}
