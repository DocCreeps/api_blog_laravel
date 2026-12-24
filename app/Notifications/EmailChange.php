<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailChange extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->url === null) {
            return (new MailMessage)->subject('Changement d’adresse demandé')
                ->line('Un changement d’adresse a été demandé sur votre compte.')
                ->line('Si ce n’est pas vous, changez votre mot de passe.');
        }

        return (new MailMessage)->subject('Confirmez votre nouvelle adresse')
            ->action('Confirmer', $this->url)->line('Ce lien expire dans 60 minutes.');
    }
}
