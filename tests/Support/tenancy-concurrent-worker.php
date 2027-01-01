<?php

require dirname(__DIR__).'/bootstrap-tenancy-pgsql.php';

use App\Modules\Bookings\Services\CrewAssignments;
use App\Modules\Bookings\Services\ProjectCreation;
use App\Modules\Finance\Services\PaymentPosting;
use App\Modules\IdentityAndOrganizations\DTOs\MemberContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantPrivateFiles;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use App\Modules\Workforce\Services\TaskWrites;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TenancyPostgresEnvironment;

try {
    $manifest = TenancyPostgresEnvironment::load();
    $input = $argv[1] ?? '';
    if (! is_file($input) || dirname(realpath($input)) !== realpath($manifest['root']) || ! TenantPrivateFiles::isPrivate($input, true)) {
        throw new RuntimeException('Isolated worker input required.');
    }
    $data = json_decode(file_get_contents($input), true, 512, JSON_THROW_ON_ERROR);
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    TenancyPostgresEnvironment::guard($app, $manifest);
    $app->make(Kernel::class)->bootstrap();
    if ($data['operation'] === 'provision') {
        app(TenantProvisioning::class)->provision($data['tenant']);
        $id = $data['tenant'];
    } else {
        $actor = new MemberContext($data['principal'], $data['agency'], $data['membership']);
        app(TenantContext::class)->select($actor);
        $id = match ($data['operation']) {
            'task_transition' => app(TaskWrites::class)->transition($actor, $data['task'], $data['payload'])->id,
            'payment' => app(PaymentPosting::class)->post($actor, $data['payload'])['payment']['id'],
            'payment_adjust' => app(PaymentPosting::class)->adjust($actor, $data['payment'], $data['payload'])['payment']['id'],
            'create' => app(ProjectCreation::class)->create($actor, $data['payload']),
            'assign' => app(CrewAssignments::class)->assign($actor, $data['event'], $data['payload'], $data['project']),
            default => throw new RuntimeException('Unknown isolated operation.'),
        };
    }
    echo json_encode(['status' => 200, 'id' => $id]);
} catch (ValidationException $error) {
    echo json_encode(['status' => $error->status]);
} catch (HttpException $error) {
    echo json_encode(['status' => $error->getStatusCode()]);
} catch (Throwable $error) {
    echo json_encode(['status' => 500, 'failure_type' => $error::class]);
} finally {
    if (isset($app)) {
        app(TenantContext::class)->clear();
    }
}
