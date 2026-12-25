<?php

declare(strict_types=1);

namespace App\Enums;

enum PricingSource: string
{
    case PriceList = 'price_list';
    case VolumeTier = 'volume_tier';
    case Base = 'base';
}
