# Pixera repository and service guide

Status: **PROVISIONAL Phase 0.5 conventions, pending approval**. Follow [ADR-002](../architecture/decisions/ADR-002-domain-repository-pattern.md), [module guide](module-development-guide.md) and [coding standards](coding-standards.md). Examples are Markdown-only illustrations, not implemented modules, approved schemas or an authorization policy.

## Choose boundaries by intent

A repository provides meaningful domain persistence operations: accessible records, versioned quotation snapshots, payment history or an assignment calendar. Use it when hiding scoped query/aggregate persistence improves ownership/testing. Do not create an interface for every Eloquent model/method, a generic BaseRepository/BaseService, or a service that only calls the repository again.

A Controller handles transport; a Form Request validates intended data; a Policy checks authority; an Action coordinates one business operation and its local transaction; a Service implements a reusable cohesive capability. Repositories compose Eloquent queries, persistence locks and efficient loading; models hold persistence relationships/casts. Neither validation nor a tenant scope alone is authorization. DTOs crossing owner boundaries expose intended data, never builders/provider SDK types.

## Illustrative typed query contract

These hypothetical member-owned records do not specify a real Pixera workflow. VerifiedMemberContext is a demonstration type whose values must come from the reviewed server authentication/membership/policy boundary; constructing it from request agency_id is unsafe. Full access/record-field policy still applies. No guest/registered-client rule can be inferred from this member-only example.

~~~php
<?php

declare(strict_types=1);

namespace App\Modules\ExampleModule\DTOs;

use InvalidArgumentException;

final readonly class VerifiedMemberContext
{
    public function __construct(
        public string $agencyId,
        public int $userId,
    ) {}
}

final readonly class RecordFilter
{
    public function __construct(
        public ?string $label,
        public int $page,
        public int $perPage,
    ) {
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new InvalidArgumentException('Invalid illustrative page bounds.');
        }
    }
}

final readonly class RecordSummary
{
    public function __construct(
        public string $id,
        public string $label,
    ) {}
}
~~~

The hard bound 50 is synthetic for the example, **not a selected product quota**. Public request validation and approved per-use-case bounds remain necessary. In actual files use one class per file matching its namespace/path; the grouped example is only for readability.

~~~php
<?php

declare(strict_types=1);

namespace App\Modules\ExampleModule\Contracts;

use App\Modules\ExampleModule\DTOs\RecordFilter;
use App\Modules\ExampleModule\DTOs\RecordSummary;
use App\Modules\ExampleModule\DTOs\VerifiedMemberContext;
use Illuminate\Pagination\LengthAwarePaginator;

interface VisibleRecordRepository
{
    /** @return LengthAwarePaginator<int, RecordSummary> */
    public function paginateAssignedTo(
        VerifiedMemberContext $context,
        RecordFilter $filter,
    ): LengthAwarePaginator;
}
~~~

## Illustrative Eloquent adapter and binding

Record is an unimplemented example model with hypothetical agency_id and assigned_user_id columns. The adapter encodes this example contract's tenant **and assignment** restriction, fixed ordering, bound equality filter and projection. Real domains use their reviewed permissions/relationships, and eager-load only required authorized relations. Do not copy this as a universal ownership rule.

~~~php
<?php

declare(strict_types=1);

namespace App\Modules\ExampleModule\Repositories;

use App\Modules\ExampleModule\Contracts\VisibleRecordRepository;
use App\Modules\ExampleModule\DTOs\RecordFilter;
use App\Modules\ExampleModule\DTOs\RecordSummary;
use App\Modules\ExampleModule\DTOs\VerifiedMemberContext;
use App\Modules\ExampleModule\Models\Record;
use Illuminate\Pagination\LengthAwarePaginator;

final class EloquentVisibleRecordRepository implements VisibleRecordRepository
{
    /** @return LengthAwarePaginator<int, RecordSummary> */
    public function paginateAssignedTo(
        VerifiedMemberContext $context,
        RecordFilter $filter,
    ): LengthAwarePaginator {
        $query = Record::query()
            ->where('agency_id', $context->agencyId)
            ->where('assigned_user_id', $context->userId)
            ->select(['id', 'label']);

        if ($filter->label !== null) {
            $query->where('label', $filter->label);
        }

        return $query
            ->orderBy('id')
            ->paginate($filter->perPage, ['*'], 'page', $filter->page)
            ->through(fn (Record $record): RecordSummary => new RecordSummary(
                (string) $record->id,
                (string) $record->label,
            ));
    }
}
~~~

~~~php
<?php

declare(strict_types=1);

namespace App\Modules\ExampleModule\Providers;

use App\Modules\ExampleModule\Contracts\VisibleRecordRepository;
use App\Modules\ExampleModule\Repositories\EloquentVisibleRecordRepository;
use Illuminate\Support\ServiceProvider;

final class ExampleModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            VisibleRecordRepository::class,
            EloquentVisibleRecordRepository::class,
        );
    }
}
~~~

No caller receives an Eloquent builder/model or controls ordering columns. The use case injects VisibleRecordRepository through its constructor, rather than app()/new EloquentVisibleRecordRepository. Adding a read Action that only forwards this call is unnecessary. API Resources adapt the DTO paginator to the existing response contract. The examples are syntax-checkable fragments with hypothetical types; lint is not application/PHPStan or security verification.

## Query, write and transaction rules

- Scope at query creation, including eager loads, exists/unique validation, nested parent IDs, joins and aggregates. No optional null tenant meaning “all agencies.” Registered/guest repositories require the exact verified authorization/subject context, not this member DTO.
- Bound pagination/filter/sort/search; fixed deterministic ordering, selected columns, measured query counts and appropriate indexes. Avoid repeated per-row relationship queries in loops or Resources. Reporting reads through owner-approved contracts/projections, not unreviewed cross-module ORM.
- Actions own the complete atomic use case, including mutation, idempotency, audit/outbox facts. Repository methods may apply required row locks within that transaction but never commit a hidden independent transaction.
- Validate business state again under the transaction/lock. Mutable exists/unique request checks cannot prevent a race; enforce tenant/parent constraints and unique/version guards. Lock shared aggregate rows in stable order. Deadlock retry must not duplicate external effects.
- External I/O occurs after commit via an approved durable intent/job; a rollback must not leave a “successful” notification. An uncertain provider timeout is not safe automatic replay without Q-14 policy.
- Cross-module operations use public owner contracts; document transaction participation and failure semantics. No other module's internal models or backdoor unscoped repository method. No speculative distributed transaction layer.
- Missing/foreign references yield a safe domain result/exception; expected conflicts and transient persistence failures map deliberately to documented API outcomes. Never swallow exceptions as empty authorized data.
- Q-07 money/formulas, Q-06 scheduling conflicts and Q-09 state/selection rules remain deferred; repository signatures must not bake them in before approval.

## Tests and optimization evidence

Unit-test pure decisions and Action orchestration where a contract fake represents an actual boundary; do not mock Eloquent to prove its query. Feature/repository integration tests use real records/queries to verify same-user multiple-agency scope, cross-tenant/nested-parent denials, assignment/subject restrictions, filters, paging, DTO fields and transaction rollback. PostgreSQL-specific constraints, locks, ordering/operators and concurrency require PostgreSQL-backed tests after live safety approval.

Use meaningful contract tests for alternative adapters, bounded query-count/N+1 regression cases when relevant and representative EXPLAIN after isolated DB authorization. SQLite success does not prove PostgreSQL correctness. No global RefreshDatabase, baseline suppression or new test dependency. See [testing standards](../testing/testing-strategy.md#phase-05-testing-standards).
