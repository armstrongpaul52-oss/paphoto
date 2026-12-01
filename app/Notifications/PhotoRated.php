<?php

namespace App\Notifications;

use App\Models\Rating;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PhotoRated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $photoId,
        public string $sku,
        public string $title,
        public string $galleryName,
        public int $stars,
        public string $raterName,
    ) {}

    public static function fromRating(Rating $rating): self
    {
        $rating->loadMissing(['photo.gallery', 'user']);

        return new self(
            photoId: $rating->photo->getKey(),
            sku: $rating->photo->sku,
            title: $rating->photo->title,
            galleryName: $rating->photo->gallery->name,
            stars: $rating->stars,
            raterName: $rating->user_id === null ? __('A visitor') : $rating->user->name,
        );
    }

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
            ->subject(__('New rating for :sku', ['sku' => $this->sku]))
            ->line($this->message())
            ->action(__('View image'), route('admin.photos.edit', $this->photoId));
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'photo_rated',
            'photo_id' => $this->photoId,
            'sku' => $this->sku,
            'title' => $this->title,
            'gallery' => $this->galleryName,
            'stars' => $this->stars,
            'user' => $this->raterName,
            'message' => $this->message(),
        ];
    }

    private function message(): string
    {
        return __(':user rated ":title" (:sku) :stars out of 5 stars.', [
            'user' => $this->raterName,
            'title' => $this->title,
            'sku' => $this->sku,
            'stars' => $this->stars,
        ]);
    }
}
