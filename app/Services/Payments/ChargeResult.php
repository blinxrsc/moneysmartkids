<?php

namespace App\Services\Payments;

final class ChargeResult
{
    private function __construct(public readonly bool $success, public readonly ?string $reference, public readonly ?string $error) {}

    public static function paid(string $reference): self
    {
        return new self(true, $reference, null);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }
}
