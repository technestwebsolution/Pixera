<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Services;

use App\Modules\IdentityAndOrganizations\Contracts\SimulatedIdentityDelivery;
use App\Modules\IdentityAndOrganizations\DTOs\SimulatedDeliveryRequest;
use App\Modules\IdentityAndOrganizations\Jobs\DeliverIdentityMail;
use App\Modules\IdentityAndOrganizations\Models\AgencyInvitation;

final class IssueInvitationMessage
{
    public function __construct(private readonly IdentityLifecycleGate $gate, private readonly InvitationAuthority $authority, private readonly SimulatedIdentityDelivery $simulation) {}

    public function execute(AgencyInvitation $invitation): void
    {
        $this->gate->requireEnabled();
        $purpose = $invitation->onboarding_kind === 'new_identity' ? 'activation' : 'invitation';
        $token = bin2hex(random_bytes(32));
        $hash = $this->authority->tokenHash($invitation->id, $purpose, $token);
        $invitation->fill(['token_purpose' => $purpose, 'token_hash' => $hash, 'transport_accepted_at' => null, 'delivery_status' => $this->gate->smtpAllowed() ? 'pending' : 'simulated'])->save();
        $invitation->forceFill(['authority_hash' => $this->authority->digest($invitation)])->save();
        if ($this->gate->smtpAllowed()) {
            DeliverIdentityMail::dispatch($purpose, $invitation->id, $hash, $token)->afterCommit();
        } else {
            $this->simulation->dispatch(new SimulatedDeliveryRequest('invitation', $invitation->agency_id, 'synthetic-recipient-label', $invitation->id));
        }
    }
}
