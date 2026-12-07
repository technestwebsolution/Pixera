<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Actions\VerifyIdentityEmail;
use App\Modules\IdentityAndOrganizations\Mail\IdentityLifecycleMail;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;
use Illuminate\Auth\Passwords\PasswordBroker as IlluminatePasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

final class LifecycleMailDelivery
{
    public function __construct(private readonly IdentityLifecycleGate $gate, private readonly InvitationAuthority $authority, private readonly VerifyIdentityEmail $verification, private readonly AgencyAudit $audit) {}

    public function deliver(string $purpose, string $reference, string $fingerprint, #[\SensitiveParameter] string $secret): void
    {
        $this->gate->requireEnabled();
        if (! in_array($purpose, ['activation', 'invitation', 'password_reset', 'email_verification'], true)) {
            throw new \LogicException('Unsupported identity purpose.');
        }
        $invitation = in_array($purpose, ['activation', 'invitation'], true) ? AgencyInvitation::find($reference) : null;
        if (in_array($purpose, ['activation', 'invitation'], true) && $invitation === null) {
            return;
        }
        $transportFailed = false;
        DB::transaction(function () use ($purpose, $reference, $fingerprint, $secret, $invitation, &$transportFailed): void {
            if ($invitation !== null) {
                $agency = Agency::whereKey($invitation->agency_id)->lockForUpdate()->first();
                if ($agency?->status !== 'active') {
                    return;
                }
            }
            $user = User::whereKey($invitation->intended_user_id ?? $reference)->lockForUpdate()->first();
            if ($user === null) {
                return;
            }
            if ($invitation !== null) {
                $record = AgencyInvitation::whereKey($reference)->lockForUpdate()->firstOrFail();
                if ($record->status !== 'pending' || $record->expires_at->isPast() || $record->token_purpose !== $purpose || $record->recipient_email !== $user->email ||
                 ! hash_equals($record->token_hash, $fingerprint) || ! hash_equals($fingerprint, $this->authority->tokenHash($reference, $purpose, $secret)) ||
                 ! is_string($record->authority_hash) || ! hash_equals($record->authority_hash, $this->authority->digest($record))) {
                    return;
                }
                $table = 'agency_invitations';
                $key = ['id' => $reference];
                $status = $record->delivery_status;
                $link = $this->gate->origin().($purpose === 'activation' ? '/activate' : '/accept-invitation').'#'.http_build_query(['invitation' => $reference, 'token' => $secret]);
            } elseif ($purpose === 'password_reset') {
                $record = DB::table('password_reset_tokens')->where('email', $user->email)->lockForUpdate()->first();
                $broker = Password::broker();
                if ($record === null || (int) $record->user_id !== $user->id || $record->purpose !== 'password_reset' || $user->identity_status !== 'active' ||
                 ! hash_equals($record->token, $fingerprint) || ! ($broker instanceof IlluminatePasswordBroker) || ! $broker->tokenExists($user, $secret)) {
                    return;
                }
                $table = 'password_reset_tokens';
                $key = ['email' => $user->email];
                $status = $record->delivery_status;
                $link = $this->gate->origin().'/reset-password#'.http_build_query(['email' => $user->email, 'token' => $secret]);
            } else {
                $record = DB::table('identity_email_verifications')->where('user_id', $user->id)->lockForUpdate()->first();
                if ($record === null || $user->identity_status !== 'active' || $user->hasVerifiedEmail() || ! hash_equals($record->token_hash, $fingerprint) || ! $this->verification->validLink($user, $record, $secret)) {
                    return;
                }
                $table = 'identity_email_verifications';
                $key = ['user_id' => $user->id];
                $status = $record->delivery_status;
                $link = $this->gate->origin().'/verify-email#'.http_build_query(['verification' => $secret]);
            }
            if ($status === 'transport_accepted' || $status === 'simulated') {
                return;
            }
            if (! $this->gate->smtpAllowed()) {
                $this->failed($table, $key, $purpose, $reference, $invitation?->agency_id);

                return;
            }
            $smtp = config('mail.mailers.smtp');
            if (! is_array($smtp) || ($smtp['transport'] ?? null) !== 'smtp' || ! empty($smtp['url']) || ($smtp['require_tls'] ?? false) !== true || ! in_array($smtp['scheme'] ?? '', ['smtp', 'smtps'], true)) {
                $this->failed($table, $key, $purpose, $reference, $invitation?->agency_id);

                return;
            }
            try {
                Mail::mailer('smtp')->to($user->email)->send(new IdentityLifecycleMail($purpose, $link));
            } catch (\Throwable) {
                $this->failed($table, $key, $purpose, $reference, $invitation?->agency_id);
                $transportFailed = true;

                return;
            }
            DB::table($table)->where($key)->update(['delivery_status' => 'transport_accepted', 'transport_accepted_at' => now()]);
            $this->audit->identity(null, 'identity.transport_accepted', $invitation === null ? 'user' : 'invitation', $reference, $invitation?->agency_id, ['purpose' => $purpose, 'status' => 'transport_accepted']);
        });
        if ($transportFailed) {
            throw new \RuntimeException('Identity mail transport failed.');
        }
    }

    public function markFailed(string $purpose, string $reference, string $fingerprint): void
    {
        $hint = in_array($purpose, ['activation', 'invitation'], true) ? AgencyInvitation::find($reference) : null;
        DB::transaction(function () use ($purpose, $reference, $fingerprint, $hint): void {
            if ($hint !== null) {
                Agency::whereKey($hint->agency_id)->lockForUpdate()->firstOrFail();
                $record = AgencyInvitation::whereKey($reference)->lockForUpdate()->firstOrFail();
                if (hash_equals($record->token_hash, $fingerprint) && ! in_array($record->delivery_status, ['transport_accepted', 'simulated', 'failed'], true)) {
                    $this->failed('agency_invitations', ['id' => $reference], $purpose, $reference, $record->agency_id);
                }

                return;
            }
            if (! in_array($purpose, ['password_reset', 'email_verification'], true)) {
                return;
            }
            $user = User::whereKey($reference)->lockForUpdate()->first();
            if ($user === null) {
                return;
            }
            $table = $purpose === 'password_reset' ? 'password_reset_tokens' : 'identity_email_verifications';
            $key = $purpose === 'password_reset' ? ['email' => $user->email] : ['user_id' => $user->id];
            $row = DB::table($table)->where($key)->lockForUpdate()->first();
            $hash = $purpose === 'password_reset' ? ($row->token ?? null) : ($row->token_hash ?? null);
            if (is_string($hash) && hash_equals($hash, $fingerprint) && ! in_array($row->delivery_status, ['transport_accepted', 'simulated', 'failed'], true)) {
                $this->failed($table, $key, $purpose, $reference, null);
            }
        });
    }

    private function failed(string $table, array $key, string $purpose, string $reference, ?string $agency): void
    {
        DB::table($table)->where($key)->update(['delivery_status' => 'failed', 'transport_accepted_at' => null]);
        $this->audit->identity(null, 'identity.delivery_failed', $agency === null ? 'user' : 'invitation', $reference, $agency, ['purpose' => $purpose, 'status' => 'failed_or_unknown']);
    }
}
