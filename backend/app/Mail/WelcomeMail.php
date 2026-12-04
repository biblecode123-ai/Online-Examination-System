<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * WelcomeMail - Mailable for welcome emails
 *
 * Example usage:
 *   Mail::to($user)->send(new WelcomeMail($user));
 *
 * Or queue it:
 *   WelcomeMail::dispatch($user)->onQueue('emails');
 */
class WelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * User instance
     */
    protected User $user;

    /**
     * Additional data
     */
    protected array $data;

    /**
     * Create a new message instance
     *
     * @param  User  $user User to send welcome email to
     * @param  array  $data Additional data for the email
     */
    public function __construct(User $user, array $data = [])
    {
        $this->user = $user;
        $this->data = $data;
    }

    /**
     * Get the message envelope
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to Ofijan - Start Your Learning Journey!',
        );
    }

    /**
     * Get the message content definition
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.welcome',
            with: [
                'user' => $this->user,
                'name' => $this->user->name ?? $this->user->username,
                'email' => $this->user->email,
                ...$this->data,
            ],
        );
    }

    /**
     * Get the attachments for the message
     */
    public function attachments(): array
    {
        return [];
    }
}
