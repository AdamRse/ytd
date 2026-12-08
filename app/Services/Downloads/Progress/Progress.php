<?php

declare(strict_types=1);

namespace App\Services\Downloads\Progress;

// Avancement du téléchargement ; null = inconnu.
final readonly class Progress
{
    public function __construct(
        public ?float $percent,
        public ?int $speed,
        public ?int $eta,
    ) {}
}
