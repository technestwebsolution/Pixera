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

    public const CASHBOOK = ['finance_expenses', 'finance_expense_documents'];

    public const TASKS = ['workforce_tasks', 'workforce_task_history', 'workforce_task_documents'];

    public const MEDIA = ['agency_storage_connections', 'asset_variants', 'galleries', 'gallery_assets', 'gallery_grants', 'gallery_subjects', 'media_upload_intents', 'storage_linked_folders', 'storage_notification_channels', 'storage_oauth_states', 'storage_objects', 'storage_object_versions', 'storage_sync_cursors', 'storage_sync_work_intents', 'agency_face_quotas', 'biometric_consents', 'biometric_deletions', 'face_asset_index_states', 'face_collections', 'face_provider_references', 'face_provider_usage_logs', 'face_sandbox_run_budgets', 'face_search_matches', 'face_search_sessions', 'temporary_selfies'];

    public const TENANT = [...self::BASE_TENANT, ...self::PAYMENTS, ...self::CASHBOOK, ...self::TASKS, ...self::MEDIA];

    public const TENANT_INFRASTRUCTURE = ['tenant_identity', 'tenant_migrations', 'tenant_audit_outbox', 'tenant_business_audit_events'];

    public const CENTRAL = [
        'users', 'agencies', 'agency_memberships', 'agency_roles', 'agency_membership_roles',
        'agency_role_permissions', 'permissions', 'agency_invitations', 'agency_invitation_roles',
        'identity_email_verifications', 'password_reset_tokens', 'personal_access_tokens', 'sessions',
        'user_notification_preferences', 'platform_controls', 'platform_administrators',
        'platform_admin_permissions', 'platform_audit_events', 'cache', 'cache_locks', 'jobs',
        'job_batches', 'failed_jobs', 'migrations', 'tenant_databases', 'tenant_provisioning_operations', 'tenant_resource_routes', 'face_webhook_events', 'face_provider_concurrency_leases',
    ];

    public static function forSchema(int $version): array
    {
        return [...self::BASE_TENANT, ...($version >= 2 ? self::PAYMENTS : []), ...($version >= 3 ? self::CASHBOOK : []), ...($version >= 4 ? self::TASKS : []), ...($version >= 5 ? self::MEDIA : [])];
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
        foreach (['booking.', 'quotation.', 'lead.', 'client.', 'workforce.', 'payment.', 'cashbook.', 'task.', 'gallery.'] as $prefix) {
            if (str_starts_with($event, $prefix)) {
                return true;
            }
        }

        return in_array($event, ['agency.brand_preferences_updated', 'agency.watermark_preferences_updated',
            'agency.master_item_saved', 'agency.cover_updated', 'agency.cover_removed'], true);
    }
}
