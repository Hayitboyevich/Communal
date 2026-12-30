<?php

namespace Modules\Apartment\Enums;

enum OffenderTypeEnum: int
{
    case BSK = 1;
    case OTHER = 2;

    public function label(): string
    {
        return match ($this) {
            self::BSK => 'BSK',
            self::OTHER => 'Boshqa',
        };
    }
}
