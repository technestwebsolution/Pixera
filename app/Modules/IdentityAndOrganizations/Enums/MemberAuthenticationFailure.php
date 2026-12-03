<?php

declare(strict_types=1);

namespace App\Modules\IdentityAndOrganizations\Enums;

/** Internal classifications only; never an HTTP response or account disclosure. */
enum MemberAuthenticationFailure: string
{
    case InvalidInput = 'invalid_input';
    case MissingPrincipal = 'missing_principal';
    case MissingAgencySelection = 'missing_agency_selection';
    case NoEligibleMembership = 'no_eligible_membership';
    case InvalidSelection = 'invalid_selection';
    case ForeignPrincipal = 'foreign_principal';
    case IneligibleMembership = 'ineligible_membership';
    case AmbiguousEvidence = 'ambiguous_evidence';
    case StaleContext = 'stale_context';
    case QueryFailure = 'query_failure';
}
