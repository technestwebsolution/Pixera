<?php

namespace App\Modules\Bookings\Services;

final class BookingPermissions
{
    public const ALL = [
        'projects.view' => 'View Events and scheduling', 'projects.create' => 'Create Events',
        'projects.update' => 'Edit Events', 'projects.lifecycle' => 'Confirm and progress Events',
        'projects.convert' => 'Convert accepted quotations to Events', 'projects.events.manage' => 'Manage shoots',
        'projects.crew.manage' => 'Manage shoot crew', 'projects.deliverables.manage' => 'Manage deliverables',
        'projects.financial.view' => 'View agreed Event pricing', 'projects.documents.manage' => 'Manage private Event documents',
        'projects.notes.manage' => 'Manage Event notes', 'projects.archive' => 'Archive and restore Events',
    ];
}
