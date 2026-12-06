<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum SettlementType: string
{
    case City = 'горад';
    case Town = 'мястэчка';
    case Selo = 'сяло';
    case Village = 'вёска';
    case Zastenak = 'засценак';
    case Vakolitsa = 'ваколіца';
    case Folwark = 'фальварак';
    case Estate = 'маёнтак';
    case Slabada = 'слабада';
    case Khutor = 'хутар';
    case Vyselak = 'выселак';
    case Settlement = 'пасёлак';
    case Tract = 'урочышча';
    case Colony = 'калонія';
    case Buda = 'буда';
    case Homestead = 'сядзіба';
    case Other = 'іншае';
    case Unknown = 'невядома';

    public function label(): string
    {
        return Str::ucfirst($this->value);
    }
}
