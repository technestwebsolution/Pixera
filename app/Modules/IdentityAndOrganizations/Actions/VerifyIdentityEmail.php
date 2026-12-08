<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Actions;

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Jobs\DeliverIdentityMail;
use App\Modules\IdentityAndOrganizations\Services\AgencyAudit;
use App\Modules\IdentityAndOrganizations\Services\IdentityEmails;
use App\Modules\IdentityAndOrganizations\Services\IdentityLifecycleGate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

final class VerifyIdentityEmail
{
    public function __construct(private readonly IdentityLifecycleGate $gate, private readonly AgencyAudit $audit) {}

    public function request(string $email): void
    {
        $this->gate->requireEnabled();
        (new Timebox)->call(function () use ($email): void {
            DB::transaction(function () use ($email): void {
                $user = IdentityEmails::find($email, true);
                if ($user === null || $user->identity_status !== 'active' || $user->hasVerifiedEmail()) {
                    return;
                }
                $existing = DB::table('identity_email_verifications')->where('user_id', $user->id)->first();
                if ($existing !== null && Carbon::parse($existing->created_at)->addSeconds(60)->isFuture()) {
                    return;
                }
                $nonce = bin2hex(random_bytes(32));
                $expires = now()->addMinutes((int) config('identity.verification_minutes', 60));
                $hash = $this->tokenHash($user->id, $nonce);
                DB::table('identity_email_verifications')->updateOrInsert(['user_id' => $user->id], ['email_hash' => hash('sha256', $user->email), 'token_hash' => $hash, 'expires_at' => $expires,
                    'created_at' => now(), 'delivery_status' => $this->gate->smtpAllowed() ? 'pending' : 'simulated', 'transport_accepted_at' => null]);
                $relative = URL::temporarySignedRoute('identity.verification', $expires, ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification()), 'nonce' => $nonce], absolute: false);
                if ($this->gate->smtpAllowed()) {
                    DeliverIdentityMail::dispatch('email_verification', (string) $user->id, $hash, $relative)->afterCommit();
                    $this->audit->identity(null, 'email.verification_requested', 'user', (string) $user->id);
                } elseif ($this->gate->demoLocalCaptureAllowed() || $this->gate->localCaptureAllowed()) {
                    DB::table('identity_email_verifications')->where('user_id', $user->id)->update([
                        'delivery_status' => 'transport_accepted',
                        'transport_accepted_at' => now(),
                    ]);
                    $outboxPath = $this->gate->demoLocalCaptureAllowed() ? 'demo-state/local-outbox.json' : 'local-state/local-outbox.json';
                    $this->captureLocalDemoLink($user->email, $relative, $expires->toIso8601String(), $outboxPath);
                    $this->audit->identity(null, 'email.verification_captured_local', 'user', (string) $user->id);
                } else {
                    $this->audit->identity(null, 'email.verification_requested', 'user', (string) $user->id);
                }
            });
        }, 200000);
    }

    public function tokenHash(int $id, #[\SensitiveParameter] string $nonce): string
    {
        return hash('sha256', "email_verification\0".$id."\0".$nonce);
    }

    public function validLink(User $user, object $row, #[\SensitiveParameter] string $relative): bool
    {
        try {
            if (! str_starts_with($relative, '/verify-email/') || str_contains($relative, '#') || str_starts_with($relative, '//') || strlen($relative) > 4096) {
                return false;
            }
            if (parse_url($relative, PHP_URL_PATH) !== '/verify-email/'.$user->id.'/'.sha1($user->email)) {
                return false;
            }
            parse_str((string) parse_url($relative, PHP_URL_QUERY), $query);
            if (array_diff(array_keys($query), ['nonce', 'expires', 'signature']) || ! is_string($query['nonce'] ?? null) || preg_match('/\A[a-f0-9]{64}\z/D', $query['nonce']) !== 1) {
                return false;
            }

            return hash_equals($row->email_hash, hash('sha256', $user->email)) && hash_equals($row->token_hash, $this->tokenHash($user->id, $query['nonce'])) &&
             ! Carbon::parse($row->expires_at)->isPast() && URL::hasValidSignature(Request::create($relative, 'GET'), absolute: false);
        } catch (\Throwable) {
            return false;
        }
    }

    public function verify(#[\SensitiveParameter] string $relative): void
    {
        $this->gate->requireProof();
        $path = (string) parse_url($relative, PHP_URL_PATH);
        if (preg_match('~\A/verify-email/([1-9][0-9]*)/[a-f0-9]{40}\z~D', $path, $match) !== 1 || ($id = filter_var($match[1], FILTER_VALIDATE_INT)) === false) {
            $this->invalid();
        }
        DB::transaction(function () use ($id, $relative): void {
            $user = User::whereKey($id)->where('identity_status', 'active')->lockForUpdate()->first();
            $row = DB::table('identity_email_verifications')->where('user_id', $id)->lockForUpdate()->first();
            if ($user === null || $user->hasVerifiedEmail() || $row === null || $row->delivery_status !== 'transport_accepted' || $row->transport_accepted_at === null || ! $this->validLink($user, $row, $relative)) {
                $this->invalid();
            }
            $user->markEmailAsVerified();
            DB::table('identity_email_verifications')->where('user_id', $id)->delete();
            $this->audit->identity($id, 'email.verification_completed', 'user', (string) $id);
        });
    }

    private function captureLocalDemoLink(
        string $email,
        #[\SensitiveParameter] string $relative,
        string $expiresAt,
        string $path = 'demo-state/local-outbox.json',
    ): void {
        $entries = [];
        if (Storage::disk('local')->exists($path)) {
            $decoded = json_decode((string) Storage::disk('local')->get($path), true);
            if (is_array($decoded)) {
                $entries = array_values(array_filter($decoded, static fn (mixed $item): bool => is_array($item) && ($item['email'] ?? '') !== $email));
            }
        }

        $entries[] = [
            'email' => $email,
            'purpose' => 'email_verification',
            'verify_url' => $this->gate->origin().'/verify-email#'.http_build_query(['verification' => $relative]),
            'expires_at' => $expiresAt,
            'captured_at' => now()->toIso8601String(),
        ];

        if (count($entries) > 25) {
            $entries = array_slice($entries, -25);
        }

        Storage::disk('local')->put($path, json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['verification_url' => 'This link is invalid, expired or unavailable.']);
    }
}
