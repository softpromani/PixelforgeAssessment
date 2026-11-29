<?php

namespace App\Enums;

enum CreditTransactionType: string
{
    case TopUp = 'top_up';
    case GenerationCharge = 'generation_charge';
    case AdminAdjustment = 'admin_adjustment';
}
