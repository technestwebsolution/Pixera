<?php

declare(strict_types=1);
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;
use Tests\Fakes\IdentityAndOrganizations\RecordingSimulatedIdentityDelivery;

test('simulated delivery preserves exact correlation and never asserts real recipient proof', function (string $purpose) {
    $fake = new RecordingSimulatedIdentityDelivery;
    $request = new SimulatedDeliveryRequest($purpose, 'synthetic agency', 'synthetic recipient', 'synthetic correlation');
    $receipt = $fake->dispatch($request);
    expect($receipt->simulated)->toBeTrue();
    expect($receipt->purpose)->toBe($purpose);
    expect($receipt->agencyReference)->toBe('synthetic agency');
    expect($receipt->correlationReference)->toBe('synthetic correlation');
    expect(array_keys(get_object_vars($receipt)))->toBe(['simulated', 'purpose', 'agencyReference', 'correlationReference']);
    expect($fake->requests)->toBe([$request]);
})->with(['invitation', 'recovery']);
test('simulations record calls in order with no cross-instance state', function () {
    $fake = new RecordingSimulatedIdentityDelivery;
    $other = new RecordingSimulatedIdentityDelivery;
    $first = new SimulatedDeliveryRequest('invitation', 'agency-a', 'synthetic', 'correlation-a');
    $second = new SimulatedDeliveryRequest('recovery', 'agency-b', 'synthetic', 'correlation-b');
    $fake->dispatch($first);
    $fake->dispatch($second);
    $fake->dispatch($first);
    expect($fake->requests)->toBe([$first, $second, $first]);
    expect($other->requests)->toBe([]);
});
test('simulated requests reject malformed references before recording', function (mixed $purpose, mixed $agency, mixed $recipient, mixed $correlation) {
    $fake = new RecordingSimulatedIdentityDelivery;
    expect(fn () => $fake->dispatch(new SimulatedDeliveryRequest($purpose, $agency, $recipient, $correlation)))->toThrow(InvalidArgumentException::class);
    expect($fake->requests)->toBe([]);
})->with([
    ['unsupported', 'a', 's', 'c'], ['invitation', '', 's', 'c'], ['recovery', 'a', " \t", 'c'], ['invitation', 'a', 's', "bad\n"],
    ['invitation', 15, 's', 'c'], ['invitation', 'a', [], 'c'], ['invitation', 'a', 's', false],
]);
