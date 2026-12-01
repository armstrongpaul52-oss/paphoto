<?php

namespace App\Listeners;

use App\Models\Rating;
use App\Models\User;
use App\Models\VisitorFavorite;
use App\Support\Visitor;
use Illuminate\Auth\Events\Login;

/**
 * Moves the ratings and favourites a visitor gave before signing in onto their
 * account. Where the account already has a rating for an image, it is kept.
 */
class ClaimVisitorActivity
{
    public function __construct(private Visitor $visitor) {}

    public function handle(Login $event): void
    {
        $user = $event->user;
        $token = $this->visitor->existingToken();

        if (! $user instanceof User || $token === null) {
            return;
        }

        $alreadyRated = $user->ratings()->pluck('photo_id')->all();

        Rating::query()
            ->where('visitor_token', $token)
            ->whereNotIn('photo_id', $alreadyRated)
            ->update(['user_id' => $user->getKey(), 'visitor_token' => null]);

        Rating::query()->where('visitor_token', $token)->delete();

        $user->favoritePhotos()->syncWithoutDetaching(
            VisitorFavorite::query()->where('visitor_token', $token)->pluck('photo_id')->all(),
        );

        VisitorFavorite::query()->where('visitor_token', $token)->delete();
    }
}
