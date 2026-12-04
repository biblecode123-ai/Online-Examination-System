@component('mail::message')
# Hello {{ $name }},

You requested a password reset for your {{ config('app.name') }} account.

Click the button below to reset your password:

@component('mail::button', ['url' => $url, 'color' => 'primary'])
Reset Password
@endcomponent

This password reset link will expire in {{ config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60) }} minutes.

If you didn't request a password reset, please ignore this email or contact support if you have concerns.

Best regards,
{{ config('app.name') }} Team
@endcomponent
