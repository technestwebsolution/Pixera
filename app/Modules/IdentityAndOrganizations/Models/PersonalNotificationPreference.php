<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Models;

use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use Illuminate\Database\Eloquent\Model;

class PersonalNotificationPreference extends Model
{
    protected $table = 'user_notification_preferences';

    protected $primaryKey = 'user_id';

    protected $fillable = ['enquiries', 'messages', 'tasks', 'shoot_reminders', 'meeting_reminders', 'deliverables', 'payments_due', 'leave_expenses', 'partners', 'subscription_expiry', 'quiet_hours_enabled', 'quiet_start', 'quiet_end', 'timezone'];

    protected function casts(): array
    {
        return array_merge(array_fill_keys(SettingsCatalog::NOTIFICATION_TOPICS, 'boolean'), ['revision' => 'integer', 'quiet_hours_enabled' => 'boolean']);
    }
}
