<?php

namespace App\Enums;

enum ReceiptStatus: string
{
    case CREATED = 'CREATED';
    case PRINTED = 'PRINTED';
    case RETURNED = 'RETURNED';
}
