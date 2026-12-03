<?php

namespace App\Analysis;

use App\Enums\ItemKind;
use Carbon\CarbonImmutable;

final readonly class AnalyzedItem
{
    public function __construct(
        public ItemKind $kind,
        public string $text,
        public ?string $owner,
        public ?CarbonImmutable $dueDate,
        public ?string $duePhrase,
        public int $sourceLine,
        public int $confidence,
    ) {}
}
