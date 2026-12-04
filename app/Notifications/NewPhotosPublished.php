<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

/**
 * Tells a subscriber which new images have been added, one email for a whole batch.
 */
class NewPhotosPublished extends Notification
{
    /**
     * @param  array<string, array{name: string, url: string, count: int}>  $galleries  Keyed by gallery slug.
     */
    public function __construct(
        public int $total,
        public array $galleries,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  User  $notifiable
     */
    public function toMail(object $notifiable): MailMessage
    {
        $unsubscribe = URL::signedRoute('notifications.unsubscribe', ['user' => $notifiable->getKey()]);

        $mail = (new MailMessage)
            ->subject(trans_choice('{1} A new image on :site|[2,*] :count new images on :site', $this->total, ['site' => config('portfolio.short_name')]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(trans_choice('{1} A new image has been added to the portfolio.|[2,*] :count new images have been added to the portfolio.', $this->total));

        foreach ($this->galleries as $gallery) {
            $mail->line('- '.trans_choice('{1} :count image in :gallery|[2,*] :count images in :gallery', $gallery['count'], ['gallery' => $gallery['name']]).': '.$gallery['url']);
        }

        return $mail
            ->action(__('See the new images'), route('home'))
            ->salutation(__('Paul'))
            ->line(__('You receive this email because you asked to hear about new images. You can stop these emails at any time: :url', ['url' => $unsubscribe]))
            ->withSymfonyMessage(function (Email $message) use ($unsubscribe): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribe.'>');
            });
    }
}
