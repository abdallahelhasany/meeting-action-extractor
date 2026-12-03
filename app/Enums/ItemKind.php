<?php

namespace App\Enums;

enum ItemKind: string
{
    case Action = 'action';
    case Decision = 'decision';
    case Question = 'question';

    public function label(): string
    {
        return match ($this) {
            self::Action => 'Action items',
            self::Decision => 'Decisions',
            self::Question => 'Open questions',
        };
    }

    public function singular(): string
    {
        return match ($this) {
            self::Action => 'Action item',
            self::Decision => 'Decision',
            self::Question => 'Open question',
        };
    }
}
