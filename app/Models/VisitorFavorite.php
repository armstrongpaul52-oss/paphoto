<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An image saved by a visitor who is not signed in.
 *
 * @property int $id
 * @property string $visitor_token
 * @property int $photo_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Photo $photo
 */
#[Fillable(['visitor_token', 'photo_id'])]
class VisitorFavorite extends Model
{
    /**
     * @return BelongsTo<Photo, $this>
     */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }
}
