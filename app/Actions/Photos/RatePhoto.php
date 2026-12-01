<?php

namespace App\Actions\Photos;

use App\Models\Photo;
use App\Models\Rating;
use App\Models\User;
use App\Notifications\PhotoRated;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;

class RatePhoto
{
    /**
     * Rate a photo from one to five stars. Choosing the star a rater already gave
     * removes their rating again.
     *
     * The rater is a signed-in user, or the anonymous token of a visitor's browser.
     * Administrators are notified when a rating is added or changed.
     *
     * @return Rating|null The saved rating, or null when the rating was removed.
     */
    public function handle(User|string $rater, Photo $photo, int $stars): ?Rating
    {
        Validator::validate(['stars' => $stars], [
            'stars' => ['required', 'integer', 'between:'.Rating::MIN_STARS.','.Rating::MAX_STARS],
        ]);

        $owner = $rater instanceof User
            ? ['user_id' => $rater->getKey()]
            : ['visitor_token' => $rater];

        $existing = Rating::query()
            ->whereBelongsTo($photo)
            ->where($owner)
            ->first();

        if ($existing?->stars === $stars) {
            $existing->delete();

            return null;
        }

        $rating = Rating::query()->updateOrCreate(
            ['photo_id' => $photo->getKey(), ...$owner],
            ['stars' => $stars],
        );

        $administrators = User::query()
            ->admins()
            ->when(
                $rater instanceof User,
                fn ($query) => $query->whereKeyNot($rating->user_id),
            )
            ->get();

        Notification::send($administrators, PhotoRated::fromRating($rating));

        return $rating;
    }
}
