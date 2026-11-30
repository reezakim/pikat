<?php

namespace App\Enums;

enum InspectionType: string
{
    case Checkout = 'checkout';
    case Return = 'return';
}
