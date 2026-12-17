<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InformationFormLink extends Notification
{
    public function __construct(private string $name, private string $url, private string $expires, private ?string $note = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject('Please complete your employee information form')
            ->greeting("Hello {$this->name},")
            ->line($this->note ? 'HR has asked you to correct a few things on your employee information form: '.$this->note : 'Welcome to LN Worldwide Resources. Please fill in your employee information form online and sign it by typing your name.')
            ->action('Open Your Form', $this->url)
            ->line("This link is private to you and works until {$this->expires}. You can save a draft and come back to it.")
            ->line('Do not forward this e-mail. If you did not expect it, ignore it.');

        return $m;
    }
}
