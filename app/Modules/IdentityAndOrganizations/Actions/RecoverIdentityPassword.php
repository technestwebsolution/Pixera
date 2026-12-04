<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;
use App\Modules\IdentityAndOrganizations\Jobs\DeliverIdentityMail;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use App\Modules\IdentityAndOrganizations\Services\IdentityLifecycleGate;
use App\Modules\IdentityAndOrganizations\Services\RevokeIdentitySessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecoverIdentityPassword
{
    public function __construct(private readonly IdentityLifecycleGate $gate, private readonly AgencyAudit $audit, private readonly RevokeIdentitySessions $sessions, private readonly SimulatedIdentityDelivery $simulation) {}

    public function request(string $email): void
    {
        $this->gate->requireEnabled();
        DB::transaction(function () use ($email): void {
            $user = IdentityEmails::find($email, true);
            $this->audit->identity(null, 'password.recovery_requested', 'user', $user === null ? null : (string) $user->id);
            Password::broker()->sendResetLink(['id' => $user === null ? [] : [$user->id], 'identity_status' => 'active'], function (User $user, #[\SensitiveParameter] string $token): void {
                $smtp = $this->gate->smtpAllowed();
                DB::table('password_reset_tokens')->where('email', $user->email)->update(['user_id' => $user->id, 'purpose' => 'password_reset', 'delivery_status' => $smtp ? 'pending' : 'simulated', 'transport_accepted_at' => null]);
                $stored = DB::table('password_reset_tokens')->where('email', $user->email)->firstOrFail();
                if ($smtp) {
                    DeliverIdentityMail::dispatch('password_reset', (string) $user->id, $stored->token, $token)->afterCommit();
                } else {
                    $this->simulation->dispatch(new SimulatedDeliveryRequest('recovery', 'global-identity', 'synthetic-recipient-label', (string) $user->id));
                }
            });
        });
    }

    public function reset(#[\SensitiveParameter] array $input): void
    {
        $this->gate->requireProof();
        DB::transaction(function () use ($input): void {
            $user = IdentityEmails::find($input['email'], true);
            $row = DB::table('password_reset_tokens')->where('email', $user->email ?? '')->lockForUpdate()->first();
            if ($user === null || $user->identity_status !== 'active' || $row === null || (int) $row->user_id !== $user->id || $row->purpose !== 'password_reset' || $row->delivery_status !== 'transport_accepted' || $row->transport_accepted_at === null) {
                $this->invalid();
            }
            $result = Password::broker()->reset([...$input, 'email' => $user->email, 'identity_status' => 'active'], function (User $user, #[\SensitiveParameter] string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $this->sessions->execute($user);
                $this->audit->identity($user->id, 'password.reset_completed', 'user', (string) $user->id);
            });
            if ($result !== Password::PASSWORD_RESET) {
                $this->invalid();
            }
        });
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['token' => 'This link is invalid, expired or unavailable.']);
    }
}
