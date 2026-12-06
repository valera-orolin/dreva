<?php

namespace App\Enums;

enum DateEvent: string
{
    case Birth = 'Birth';
    case Baptism = 'Baptism';
    case Marriage = 'Marriage';
    case Death = 'Death';
    case Burial = 'Burial';
    case Unspecified = 'Unspecified';
}
