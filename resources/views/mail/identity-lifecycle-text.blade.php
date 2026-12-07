Pixera

{{ match($purpose) { 'activation' => 'Activate your account and choose your own password.', 'invitation' => 'Explicitly accept your agency invitation.', 'password_reset' => 'Reset your password.', default => 'Verify your current email address.' } }}

This confidential link expires and can be used once:
{{-- This is the plain-text channel; preserve the server-generated URL separators. --}}
{!! $actionUrl !!}

Do not forward it. If you did not expect this message, do not use the link.
