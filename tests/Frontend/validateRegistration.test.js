import assert from 'node:assert/strict';
import { test } from 'node:test';
import { validateRegistration } from '../../resources/js/features/auth/validateRegistration.js';
const valid = () => ({ full_name: 'Synthetic Owner', agency_name: 'Synthetic Studio', email: 'owner@example.test', phone: '+919876543210', password: 'synthetic-long-password', password_confirmation: 'synthetic-long-password' });

test('complete registration requires a phone number', () => { assert.deepEqual(validateRegistration(valid()), {}); const input = valid(); input.phone = ''; assert.ok(validateRegistration(input).phone); });
for (const field of ['full_name', 'agency_name', 'email', 'password', 'password_confirmation']) {
    test(`registration requires ${field}`, () => { const input = valid(); input[field] = ''; assert.ok(validateRegistration(input)[field]); });
}
test('password confirmation uses exact contents', () => { const input = valid(); input.password_confirmation += ' '; assert.ok(validateRegistration(input).password_confirmation); });
test('registration rejects short passwords without changing sign-in rules', () => { const input = valid(); input.password = 'short'; input.password_confirmation = 'short'; assert.ok(validateRegistration(input).password); });
test('registration enforces the bcrypt byte boundary for Unicode passwords', () => { const input = valid(); input.password = 'અ'.repeat(25); input.password_confirmation = input.password; assert.ok(validateRegistration(input).password); });
test('registration rejects malformed email and overly long contact fields', () => { const input = valid(); input.email = 'invalid'; input.phone = '1'.repeat(33); assert.ok(validateRegistration(input).email); assert.ok(validateRegistration(input).phone); });
