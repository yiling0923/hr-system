<?php

namespace App\Enums;

enum EmploymentStatus: string
{
    case Active = 'Active';
    case Intern = 'Intern';
    case Probation = 'Probation';
    case PromotionProbation = 'Promotion probation';
    case Exiting = 'Exiting';
    case Exited = 'Exited';

    /** Badge colour class used in tables and headers. */
    public function badge(): string
    {
        return match ($this) {
            self::Active => 'b-green',
            self::Intern => 'b-purple',
            self::Probation => 'b-amber',
            self::PromotionProbation => 'b-orange',
            self::Exiting => 'b-red',
            self::Exited => 'b-grey',
        };
    }
}
