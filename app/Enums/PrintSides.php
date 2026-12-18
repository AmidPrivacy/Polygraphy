<?php

namespace App\Enums;

enum PrintSides: string
{
    case Single = 'single';
    case Double = 'double';

    public function labelAz(): string
    {
        return match ($this) {
            self::Single => 'Təküzlü',
            self::Double => 'İkiüzlü',
        };
    }
}
