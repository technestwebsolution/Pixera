<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

final class SettingsCatalog
{
    public const LIST_CATEGORIES = ['lead_sources', 'teams', 'crew_roles', 'deliverable_types', 'leave_types'];

    public const NOTIFICATION_TOPICS = ['enquiries', 'messages', 'tasks', 'shoot_reminders', 'meeting_reminders', 'deliverables', 'payments_due', 'leave_expenses', 'partners', 'subscription_expiry'];

    public const WATERMARK_POSITIONS = ['top-left', 'top-right', 'center', 'bottom-left', 'bottom-right', 'repeated-diagonal'];

    public const WATERMARK_FONT_STYLES = ['sans', 'serif', 'bold', 'script', 'mono'];
}
