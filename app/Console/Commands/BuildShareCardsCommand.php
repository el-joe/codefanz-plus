<?php

namespace App\Console\Commands;

use App\Enums\MediaStatus;
use App\Jobs\OptimizeImage;
use App\Models\Media;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Backfill: gives every ready, still library image the 1200×630 JPEG share card (Open Graph / Twitter) that
 * OptimizeImage now creates on upload. Safe to re-run — media that already has one is skipped unless --force.
 */
#[Signature('media:share-cards {--force : Rebuild existing share cards too}')]
#[Description('Create the 1200×630 JPEG Open Graph share card for library images that do not have one')]
class BuildShareCardsCommand extends Command
{
    public function handle(): int
    {
        $manager = ImageManager::usingDriver(Driver::class);
        $created = 0;
        $failed = 0;

        Media::query()
            ->where('status', MediaStatus::Ready)
            ->where('is_animated', false)
            ->when(! $this->option('force'), fn ($query) => $query->whereDoesntHave('variants', fn ($variants) => $variants->where('format', 'jpg')))
            ->orderBy('id')
            ->chunkById(50, function ($media) use ($manager, &$created, &$failed): void {
                foreach ($media as $item) {
                    try {
                        $source = Storage::disk($item->original_disk)->get($item->original_path) ?? throw new \RuntimeException('Original file is missing.');
                        OptimizeImage::storeShareCardVariant($item, $manager, $source);
                        $created++;
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->components->warn("Media {$item->uuid}: {$exception->getMessage()}");
                    }
                }
            });

        $this->components->info("Created {$created} share card(s); {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
