<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Enums;

/** Describes a pure decision, not persisted session state. */
enum MemberSessionState: string
{
    case Unauthenticated = 'unauthenticated';
    case IdentityOnly = 'identity_only';
    case Selected = 'selected';
    case InvalidContext = 'invalid_context';
}
