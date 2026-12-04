<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Welcome to ' . config('app.name') . '!')
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('Your account has been created successfully. We are excited to have you on board.')
            ->action('Go to Dashboard', config('app.frontend_url', config('app.url')))
            ->line('Start exploring exams, scholarships, and more.')
            ->salutation('Welcome aboard! — ' . config('app.name') . ' Team');
    }

    public function toArray($notifiable): array
    {
        return [
            'type'    => 'welcome',
            'title'   => 'Welcome to ' . config('app.name') . '!',
            'message' => 'Your account has been created successfully.',
            'url'     => config('app.frontend_url', config('app.url')),
        ];
    }
}
