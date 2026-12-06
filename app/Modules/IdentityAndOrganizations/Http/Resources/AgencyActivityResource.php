<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Http\Resources;

use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use App\Modules\IdentityAndOrganizations\Services\SettingsCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin IdentityAuditEvent */
final class AgencyActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $labels = [
            'agency.settings_updated' => 'Studio settings updated',
            'agency.logo_updated' => 'Studio logo changed', 'agency.logo_removed' => 'Studio logo removed',
            'agency.cover_updated' => 'Studio cover changed', 'agency.cover_removed' => 'Studio cover removed',
            'agency.brand_preferences_updated' => 'Brand preferences updated',
            'agency.watermark_preferences_updated' => 'Watermark preferences updated',
            'agency.master_item_saved' => 'Studio list item updated',
            'user.notification_preferences_updated' => 'Personal notification preferences updated',
            'invitation.created' => 'Employee invited', 'invitation.revoked' => 'Employee invitation revoked',
            'membership.deactivated' => 'Membership deactivated', 'role.updated' => 'Role permissions updated',
        ];
        $reference = $this->target_reference;
        $safeReference = is_string($reference) && preg_match('/\A(?:[0-9]+|[0-9a-f-]{36})\z/i', $reference) === 1;

        return ['id' => $this->id, 'event' => $this->event, 'description' => $labels[$this->event] ?? 'Studio activity recorded',
            'actor_user_id' => $this->actor_user_id, 'actor_kind' => $this->actor_kind,
            'actor_name' => $this->resource->getAttribute('current_actor_name'), 'actor_name_is_current' => true,
            'target_type' => $this->target_type, 'target_reference' => $safeReference ? $reference : null,
            'changes' => $this->safeDetails(), 'created_at' => $this->created_at?->toIso8601String()];
    }

    private function safeDetails(): array
    {
        $changes = $this->resource->getAttribute('changes');
        $changes = is_array($changes) ? $changes : [];
        $allowed = ['name', 'contact_email', 'phone', 'address_line_1', 'address_line_2', 'city', 'region', 'postal_code', 'country',
            'timezone', 'currency', 'whatsapp_phone', 'instagram_username', 'client_brand_color', 'short_description', 'about_us',
            'show_deliverable_deadlines', 'status', 'onboarding_status', 'role_ids', 'permission_keys'];
        $fields = is_array($changes['fields'] ?? null) ? $changes['fields'] : array_keys($changes);
        $details = ['fields' => array_values(array_filter($fields, fn ($field) => is_string($field) && in_array($field, $allowed, true)))];
        if (in_array($changes['category'] ?? null, SettingsCatalog::LIST_CATEGORIES, true)) {
            $details['category'] = $changes['category'];
        }
        if (is_bool($changes['archived'] ?? null)) {
            $details['archived'] = $changes['archived'];
        }

        return $details;
    }
}
