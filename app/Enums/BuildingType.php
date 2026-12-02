<?php

namespace App\Enums;

enum BuildingType: string
{
    case UNKNOWN = 'unknown';
    case RESIDENTIAL = 'residential';
    case COMMERCIAL = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::UNKNOWN => 'Neznámá',
            self::RESIDENTIAL => 'Bytová',
            self::COMMERCIAL => 'Nebytová',
        };
    }

    public function snake(): string
    {
        return match ($this) {
            self::UNKNOWN => 'neznama',
            self::RESIDENTIAL => 'bytova',
            self::COMMERCIAL => 'nebytova',
        };
    }
}
