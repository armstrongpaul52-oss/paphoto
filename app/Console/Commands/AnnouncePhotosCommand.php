<?php

namespace App\Console\Commands;

use App\Models\Photo;
use App\Models\User;
use App\Notifications\NewPhotosPublished;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

#[Signature('portfolio:announce-photos {--wait=30 : Minutes an image must have been online before it is announced, so a whole upload batch goes out in one email}')]
#[Description('Email subscribers about images that were added since the last announcement')]
class AnnouncePhotosCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoff = now()->subMinutes(max(0, (int) $this->option('wait')));

        /** @var Collection<int, Photo> $photos */
        $photos = Photo::query()
            ->whereNull('announced_at')
            ->where('created_at', '<=', $cutoff)
            ->with('gallery')
            ->get();

        if ($photos->isEmpty()) {
            $this->components->info('There are no new images to announce.');

            return self::SUCCESS;
        }

        // Images in password protected (client) galleries are never announced.
        $announceable = $photos->reject(fn (Photo $photo): bool => $photo->gallery->isProtected());

        $galleries = [];

        foreach ($announceable->groupBy(fn (Photo $photo): string => $photo->gallery->slug) as $slug => $group) {
            $galleries[$slug] = [
                'name' => $group->first()->gallery->name,
                'url' => route('galleries.show', $group->first()->gallery),
                'count' => $group->count(),
            ];
        }

        $sent = 0;
        $failed = 0;

        if ($announceable->isNotEmpty()) {
            foreach (User::query()->newPhotoSubscribers()->cursor() as $user) {
                try {
                    $user->notify(new NewPhotosPublished($announceable->count(), $galleries));
                    $sent++;
                } catch (Throwable $exception) {
                    report($exception);
                    $failed++;
                }
            }
        }

        // When every email failed, try again on the next run instead of losing the announcement.
        if ($failed > 0 && $sent === 0) {
            $this->components->error("Could not send any of the {$failed} emails. The images will be announced on the next run.");

            return self::FAILURE;
        }

        Photo::query()->whereIn('id', $photos->modelKeys())->toBase()->update(['announced_at' => now()]);

        $this->components->info("Announced {$announceable->count()} image(s) to {$sent} subscriber(s)".($failed > 0 ? ", {$failed} email(s) failed." : '.'));

        return self::SUCCESS;
    }
}
