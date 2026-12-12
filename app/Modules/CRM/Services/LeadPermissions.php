<?php

declare(strict_types=1);

namespace App\Modules\CRM\Services;

final class LeadPermissions
{
    public const ALL = [
        'leads.view' => 'View agency leads',
        'leads.create' => 'Create leads',
        'leads.update' => 'Edit leads',
        'leads.assign' => 'Assign eligible agency members',
        'leads.change-stage' => 'Change lead stages and outcomes',
        'leads.follow-ups.manage' => 'Manage lead follow-ups',
        'leads.notes.create' => 'Append lead notes',
        'leads.archive' => 'Archive leads',
        'leads.restore' => 'Restore archived leads',
    ];

    public const STAGES = ['new', 'contacted', 'meeting', 'quoted', 'won', 'lost'];

    public const OPEN = ['new', 'contacted', 'meeting', 'quoted'];
}
