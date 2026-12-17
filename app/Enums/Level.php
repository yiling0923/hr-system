<?php

namespace App\Enums;

enum Level: string
{
    case Ceo = 'CEO';
    case Gm = 'GM';
    case Head = 'Head of Dept';
    case Senior2 = 'Senior 2';
    case Senior1 = 'Senior 1';
    case Junior2 = 'Junior 2';
    case Junior1 = 'Junior 1';
    case Intern = 'Intern';

    /** 0 = most senior. Used for sorting by seniority. */
    public function rank(): int
    {
        return array_search($this, self::cases(), true);
    }
}
