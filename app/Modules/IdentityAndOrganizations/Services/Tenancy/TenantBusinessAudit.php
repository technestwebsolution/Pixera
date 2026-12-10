<?php

namespace App\Modules\IdentityAndOrganizations\Services\Tenancy;

use App\Modules\IdentityAndOrganizations\Models\IdentityAuditEvent;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

final class TenantBusinessAudit
{
    public function record(array $attributes): void
    {
        $connection = TenantDatabase::connection();
        if ($connection->transactionLevel() === 0) {
            throw new RuntimeException('Business audit facts require the business transaction.');
        }
        $event = new IdentityAuditEvent($attributes);
        $event->setTable('tenant_business_audit_events')->setConnection('tenant')->save();
        $connection->table('tenant_audit_outbox')->insert(['id' => $event->id,
            'agency_id' => $attributes['agency_id'], 'payload' => json_encode($event->getAttributes(), JSON_THROW_ON_ERROR)]);
    }

    public function publish(PDO $tenant, string $agency): int
    {
        if ($tenant->inTransaction()) {
            throw new RuntimeException('Audit projection publication must follow business commit.');
        }
        $tenant->beginTransaction();
        try {
            $statement = $tenant->prepare('SELECT id,payload FROM public.tenant_audit_outbox WHERE agency_id=? AND published_at IS NULL ORDER BY created_at,id LIMIT 100 FOR UPDATE SKIP LOCKED');
            $statement->execute([$agency]);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            $central = DB::connection(config('tenancy.central_connection'));
            foreach ($rows as $row) {
                $payload = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
                if ($payload['agency_id'] !== $agency || $payload['id'] !== $row['id'] || ! TableOwnership::businessEvent($payload['event'])) {
                    throw new RuntimeException('Audit projection scope mismatch.');
                }
                $central->table('identity_audit_events')->insertOrIgnore($payload);
                $update = $tenant->prepare('UPDATE public.tenant_audit_outbox SET published_at=now() WHERE id=? AND agency_id=?');
                $update->execute([$row['id'], $agency]);
            }
            $tenant->commit();

            return count($rows);
        } catch (\Throwable $error) {
            $tenant->rollBack();
            throw $error;
        }
    }
}
