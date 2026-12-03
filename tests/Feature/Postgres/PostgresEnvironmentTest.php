<?php

test('the PostgreSQL profile boots only the approved testing connection', function () {
    expect(app()->environment())->toBe('testing')
        ->and(config('database.default'))->toBe('pgsql')
        ->and(array_keys(config('database.connections')))->toBe(['pgsql']);
});
