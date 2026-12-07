<?php

namespace App\Modules\CRM\Services;

final class ClientPermissions
{
    public const ALL = ['clients.view' => 'View agency clients', 'clients.create' => 'Create agency clients', 'clients.update' => 'Update agency clients', 'clients.archive' => 'Archive agency clients', 'clients.restore' => 'Restore agency clients', 'clients.activity.view' => 'View client activity'];
}
