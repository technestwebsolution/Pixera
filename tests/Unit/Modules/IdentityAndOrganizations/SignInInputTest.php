<?php

declare(strict_types=1);

use App\Modules\IdentityAndOrganizations\DTOs\SignInInput;

test('sign-in preserves the supplied email and exact existing password without complexity rules', function (string $password) {
    $input = new SignInInput('Artist@studio.test', $password);

    expect($input->email())->toBe('Artist@studio.test');
    expect($input->password())->toBe($password);
})->with(['binary bytes' => [chr(0).chr(255).chr(9).' '], 'short' => ['x'], 'spaces' => ['   '], 'surrounding whitespace' => [" x\t "], 'Unicode' => ['ગુજરાતી-हिन्दी']]);

test('sign-in rejects missing, malformed or wrongly typed credentials with a generic message', function (mixed $email, mixed $password) {
    expect(fn () => new SignInInput($email, $password))->toThrow(InvalidArgumentException::class, 'Invalid sign-in input.');
})->with([
    [null, null], ['', 'x'], ['   ', 'x'], ['not-an-email', 'x'], ['name@', 'x'], ['@studio.test', 'x'],
    ["artist@studio.test\r\n", 'x'], ['artist@studio.test', ''], ['artist@studio.test', null],
    [123, 'x'], [false, 'x'], [[], 'x'], [new stdClass, 'x'], ['artist@studio.test', 123],
    ['artist@studio.test', false], ['artist@studio.test', []], ['artist@studio.test', new stdClass],
]);

test('omitted credential arguments fail safely', function () {
    expect(fn () => new SignInInput)->toThrow(InvalidArgumentException::class, 'Invalid sign-in input.');
});

test('ordinary serialization and debug views do not expose credentials', function () {
    $password = 'synthetic-'.str_repeat('x', 17);
    $input = new SignInInput('artist@studio.test', $password);
    ob_start();
    var_dump($input);
    $debug = ob_get_clean();

    expect(json_encode($input, JSON_THROW_ON_ERROR))->toBe('{"redacted":true}');
    expect($debug)->not->toContain($password)->not->toContain('artist@studio.test');
    expect(print_r($input, true))->not->toContain($password)->not->toContain('artist@studio.test');
    expect(var_export($input, true))->not->toContain($password)->not->toContain('artist@studio.test');
    expect(get_object_vars($input))->toBeEmpty();
    expect(fn () => serialize($input))->toThrow(LogicException::class, 'Sign-in input cannot be serialized.');
});

test('invalid input exceptions do not include supplied credential values', function () {
    $password = 'synthetic-'.str_repeat('y', 17);
    try {
        new SignInInput('invalid-synthetic-address', $password);
        test()->fail('Invalid input was accepted.');
    } catch (InvalidArgumentException $exception) {
        expect($exception->getMessage())->toBe('Invalid sign-in input.');
        expect($exception->getTraceAsString())->not->toContain($password)->not->toContain('invalid-synthetic-address');
    }
});
