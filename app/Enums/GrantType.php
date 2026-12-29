<?php

declare(strict_types=1);

namespace App\Enums;

enum GrantType: string
{
    case Policy = 'policy';
    case Ips = 'ips';
    case Iptm = 'iptm';
    case Rdmd = 'rdmd';
    case Philhealth = 'philhealth';
}
