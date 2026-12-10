<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use InvalidArgumentException;

final class TableOwnership
{
    public const BASE_TENANT = [
        'agency_settings', 'agency_watermark_settings', 'agency_master_items',
        'crm_clients', 'crm_client_activities', 'crm_leads', 'crm_lead_activities', 'crm_lead_follow_ups',
        'finance_quotations', 'finance_quote_documents', 'finance_quote_events', 'finance_quote_revisions',
        'finance_quote_sequences', 'finance_quote_templates', 'finance_quote_template_versions',
        'booking_projects', 'booking_sequences', 'booking_events', 'booking_requirements', 'booking_assignments',
        'booking_deliverables', 'booking_documents', 'booking_notes',
        'workforce_attendance', 'workforce_leave', 'workforce_holidays',
    ];

    public const PAYMENTS = ['finance_payment_obligations', 'finance_payment_milestones', 'finance_payments', 'finance_payment_allocations', 'finance_payment_receipts', 'finance_receipt_sequences', 'finance_payment_documents', 'finance_payment_outbox'];

    public const TENANT = [...self::BASE_TENANT, ...self::PAYMENTS];

    public const TENANT_INFRASTRUCTURE = ['tenant_identity', 'tenant_migrations', 'tenant_audit_outbox', 'tenant_business_audit_events'];

    public const CENTRAL = [
        'users', 'agencies', 'agency_memberships', 'agency_roles', 'agency_membership_roles',
        'agency_role_permissions', 'permissions', 'agency_invitations', 'agency_invitation_roles',
        'identity_email_verifications', 'password_reset_tokens', 'personal_access_tokens', 'sessions',
        'user_notification_preferences', 'platform_controls', 'platform_administrators',
        'platform_admin_permissions', 'platform_audit_events', 'cache', 'cache_locks', 'jobs',
        'job_batches', 'failed_jobs', 'migrations', 'tenant_databases', 'tenant_provisioning_operations',
    ];

    public static function forSchema(int $version): array
    {
        return $version >= 2 ? self::TENANT : self::BASE_TENANT;
    }

    public static function owner(string $table): string
    {
        $table = preg_split('/\s+/u', trim($table))[0];

        return match (true) {
            in_array($table, self::TENANT, true), in_array($table, self::TENANT_INFRASTRUCTURE, true) => 'tenant',
            in_array($table, self::CENTRAL, true) => 'central',
            $table === 'identity_audit_events' => 'mixed',
            default => throw new InvalidArgumentException('Database table ownership must be explicitly registered.'),
        };
    }

    public static function businessEvent(string $event): bool
    {
        foreach (['booking.', 'quotation.', 'lead.', 'client.', 'workforce.', 'payment.'] as $prefix) {
            if (str_starts_with($event, $prefix)) {
                return true;
            }
        }

        return in_array($event, ['agency.brand_preferences_updated', 'agency.watermark_preferences_updated',
            'agency.master_item_saved', 'agency.cover_updated', 'agency.cover_removed'], true);
    }
}
