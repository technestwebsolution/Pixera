import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validateSignIn } from '../../resources/js/features/auth/validateSignIn.js';

test('empty credentials explain both required fields', () => {
    assert.deepEqual(validateSignIn('', ''), {
        email: 'Enter your email address.',
        password: 'Enter your password.',
    });
});

test('blank email is treated as missing', () => {
    assert.equal(validateSignIn('   ', 'existing-password').email, 'Enter your email address.');
});

for (const email of ['not-an-email', 'name@', '@studio.test', 'name @studio.test']) {
    test(`malformed email is rejected: ${email}`, () => {
        assert.equal(validateSignIn(email, 'existing-password').email, 'Enter a valid email address.');
    });
}

test('surrounding email whitespace does not reject a valid address', () => {
    assert.deepEqual(validateSignIn(' artist@studio.test ', 'existing-password'), { email: '', password: '' });
});

test('login does not impose registration password complexity', () => {
    assert.deepEqual(validateSignIn('artist@studio.test', 'x'), { email: '', password: '' });
});

test('existing passwords are not trimmed or transformed', () => {
    assert.equal(validateSignIn('artist@studio.test', ' ').password, '');
});
