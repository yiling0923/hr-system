<?php

namespace App\Enums;

enum CandidateStage: string
{
    case Applied = 'Applied';
    case Interview1 = 'Interview 1';
    case Interview2 = 'Interview 2';
    case Reviewing = 'Reviewing';
    case HireDecision = 'Hire decision';
    case Offer = 'Offer';
    case Hired = 'Hired';
    case Rejected = 'Rejected';

    public function badge(): string
    {
        return match ($this) {
            self::Applied => 'b-purple',
            self::Interview1, self::Interview2 => 'b-blue',
            self::Reviewing => 'b-teal',
            self::HireDecision => 'b-amber',
            self::Offer => 'b-orange',
            self::Hired => 'b-green',
            self::Rejected => 'b-red',
        };
    }

    public function isActive(): bool
    {
        return ! in_array($this, [self::Hired, self::Rejected], true);
    }
}
