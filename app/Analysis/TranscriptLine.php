<?php

namespace App\Analysis;

final readonly class TranscriptLine
{
    public function __construct(
        public int $number,
        public ?string $speaker,
        public string $text,
    ) {}
}
