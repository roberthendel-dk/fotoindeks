<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

/** Fejl i brugerens input. Beskeden vises direkte i brugerfladen og skal være forståelig. */
final class ValidationError extends \RuntimeException
{
    /** @param array<string,string> $fields */
    public function __construct(string $message, public readonly array $fields = [], public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
