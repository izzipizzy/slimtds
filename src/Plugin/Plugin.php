<?php

declare(strict_types=1);

namespace App\Plugin;

interface Plugin
{
    public function id(): string;

    /**
     * Validated, public configuration. Never include secrets.
     * @return array<string, mixed>
     */
    public function configuration(string $json): array;
}
