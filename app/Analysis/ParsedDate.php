<?php

namespace App\Analysis;

use Carbon\CarbonImmutable;

final readonly class ParsedDate
{
    public function __construct(
        public CarbonImmutable $date,
        public string $phrase,
    ) {}
}
