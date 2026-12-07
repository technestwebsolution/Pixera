<?php

declare(strict_types=1);

namespace App\Modules\Workforce\Services;

final class WorkforcePermissions
{
    public const ALL = [
        'crew.view' => 'View crew schedule',
        'crew.requests.view' => 'View freelancer requests',
        'attendance.view' => 'View own attendance',
        'attendance.record' => 'Record own attendance',
        'attendance.team' => 'View team attendance',
        'leave.view' => 'View and request own leave',
        'leave.review' => 'Review team leave',
        'leave.decide' => 'Approve or reject another member’s leave',
        'holidays.view' => 'View studio holidays',
        'holidays.manage' => 'Manage studio holidays',
    ];
}
