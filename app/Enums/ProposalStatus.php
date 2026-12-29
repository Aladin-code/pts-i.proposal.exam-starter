<?php

declare(strict_types=1);

namespace App\Enums;

enum ProposalStatus: string
{
    case Draft = 'draft';
    case DivisionReview = 'division-review';
    case SeniorOfficerReview = 'senior-officer-review';
    case Assigned = 'assigned';
    case InHouseReview = 'in-house-review';
    case ReturnedIncomplete = 'returned-incomplete';
    case Resubmitted = 'resubmitted';
    case RecommendedForApproval = 'recommended-for-approval';
    case Approved = 'approved';
    case Disapproved = 'disapproved';
}
