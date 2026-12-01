<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContactMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $senderName,
        public string $senderEmail,
        public string $body,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * The in-app notification is stored immediately so it is never lost when no
     * queue worker is running. Only the email is sent through the queue.
     *
     * @return array<string, string|null>
     */
    public function viaConnections(): array
    {
        return [
            'database' => 'sync',
            'mail' => null,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('New message from :name', ['name' => $this->senderName]))
            ->replyTo($this->senderEmail, $this->senderName)
            ->line(__(':name (:email) sent you a message:', ['name' => $this->senderName, 'email' => $this->senderEmail]))
            ->line($this->body);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'contact_message',
            'name' => $this->senderName,
            'email' => $this->senderEmail,
            'body' => $this->body,
            'message' => __('New message from :name', ['name' => $this->senderName]),
        ];
    }
}
