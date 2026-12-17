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
}
