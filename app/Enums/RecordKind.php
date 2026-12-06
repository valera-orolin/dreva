<?php

namespace App\Enums;

enum RecordKind: string
{
    case BirthBaptism = 'BirthBaptism';
    case Marriage = 'Marriage';
    case DeathBurial = 'DeathBurial';
    case RevisionHousehold = 'RevisionHousehold';
}
