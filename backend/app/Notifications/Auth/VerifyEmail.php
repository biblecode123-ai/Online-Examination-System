<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * Email verification mail that produces an API-friendly verification URL
 * (/api/v1/...) instead of Laravel's default web route, keeping the SPA
 * (no web session) flow working end to end.
 */
class VerifyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Build a signed, expiring, tamper-proof verification URL.
     *
     * Mirrors Laravel's VerifyEmail::verificationUrl() but points at the
     * API (v1) and lets APP_FRONTEND_URL route the student back into the
     * SPA after verification.
     */
    protected function verificationUrl($notifiable): string
    {
        $appId = $notifiable->getKey();
        $hash = sha1($notifiable->email);

        $apiUrl = URL::temporarySignedRoute(
            'auth.email.verify',
            Carbon::now()->addMinutes(Config::get('auth.verification.expire', 60)),
            [
                'id' => $appId,
                'hash' => $hash,
            ]
        );

        // Hand the SPA a front-end URL carrying the signed link's query
        // (id, hash, expires, signature). The SPA's /verify-email route calls
        // the signed API endpoint itself — no web session involved.
        $frontend = rtrim((string) config('app.frontend_url'), '/');
        if ($frontend !== '') {
            $query = parse_url($apiUrl, PHP_URL_QUERY) ?? '';

            return $frontend.'/verify-email'.($query !== '' ? "?{$query}" : '');
        }

        return $apiUrl;
    }

    public function toMail($notifiable): MailMessage
    {
        $verifyUrl = $this->verificationUrl($notification = $notifiable);

        return (new MailMessage)
            ->subject('Verify your Ofijan email address')
            ->greeting('Hello '.($notifiable->name ?? 'there').'!')
            ->line('Please confirm your email address to finish setting up your Ofijan account.')
            ->line('This link expires in '.Config::get('auth.verification.expire', 60).' minutes.')
            ->action('Verify Email Address', $verifyUrl)
            ->line('If you did not create an Ofijan account, you can ignore this email.');
    }
}
