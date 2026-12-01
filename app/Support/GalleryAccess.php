<?php

namespace App\Support;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Decides who may see which galleries. Client galleries are protected by a
 * password and stay unlocked for the rest of the visitor's session.
 */
class GalleryAccess
{
    private const SESSION_KEY = 'unlocked_galleries';

    public function canView(Gallery $gallery, ?User $user = null): bool
    {
        if (! $gallery->isProtected() || $user?->is_admin) {
            return true;
        }

        return $this->isUnlocked($gallery);
    }

    /**
     * Unlock a protected gallery for this session when the password is correct.
     */
    public function unlock(Gallery $gallery, string $password): bool
    {
        if (! $gallery->isProtected() || ! Hash::check($password, (string) $gallery->password)) {
            return false;
        }

        session()->put(self::SESSION_KEY.'.'.$gallery->getKey(), $this->fingerprint($gallery));

        return true;
    }

    /**
     * The ids of every gallery this visitor may currently see.
     *
     * @return list<int>
     */
    public function accessibleGalleryIds(?User $user = null): array
    {
        if ($user?->is_admin) {
            return array_values(Gallery::query()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        }

        $open = Gallery::query()->whereNull('password')->pluck('id');

        $unlocked = Gallery::query()
            ->whereIn('id', array_keys($this->unlockedGalleries()))
            ->get()
            ->filter(fn (Gallery $gallery): bool => $this->isUnlocked($gallery))
            ->pluck('id');

        return array_values($open->merge($unlocked)->map(fn (mixed $id): int => (int) $id)->all());
    }

    private function isUnlocked(Gallery $gallery): bool
    {
        $stored = $this->unlockedGalleries()[$gallery->getKey()] ?? null;

        return is_string($stored) && hash_equals($stored, $this->fingerprint($gallery));
    }

    /**
     * The fingerprint changes whenever the gallery password changes, which
     * locks the gallery again for everyone who had unlocked it before.
     */
    private function fingerprint(Gallery $gallery): string
    {
        return hash('sha256', (string) $gallery->password);
    }

    /**
     * @return array<int, string>
     */
    private function unlockedGalleries(): array
    {
        $unlocked = session(self::SESSION_KEY, []);

        return is_array($unlocked) ? $unlocked : [];
    }
}
