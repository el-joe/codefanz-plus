<?php

namespace App\Console\Commands;

use App\Services\SiteImages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\Encoders\AvifEncoder;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\EncoderInterface;
use Intervention\Image\Interfaces\ImageInterface;

#[Signature('site-images:build {--output= : Directory to write every file into (defaults to public/, keeping images/cinematic)} {--only= : Comma-separated image names to rebuild}')]
#[Description('Generate the responsive AVIF/WebP variants (plus the OG JPEG and the grain tile) of the static site images')]
class BuildSiteImagesCommand extends Command
{
    public function handle(): int
    {
        $root = $this->option('output') ?: public_path();
        $only = array_filter(explode(',', (string) $this->option('only')));
        $manager = ImageManager::usingDriver(Driver::class);
        $quality = config('codefanz.media.quality');
        $rows = [];

        foreach (SiteImages::definitions() as $name => $definition) {
            if ($only !== [] && ! in_array($name, $only, true)) {
                continue;
            }

            $source = SiteImages::sourcePath($name);

            if (! File::exists($source)) {
                $this->error("Missing source image {$source}.");

                return self::FAILURE;
            }

            $bytes = File::get($source);

            foreach (SiteImages::widths($name) as $width) {
                $encoders = [
                    'avif' => new AvifEncoder(quality: $quality['avif'], strip: true),
                    'webp' => new WebpEncoder(quality: $quality['webp'], strip: true),
                ];

                foreach ($encoders as $format => $encoder) {
                    $path = $root.'/'.SiteImages::path($name, $width, $format);
                    $size = $this->write($manager->decode($bytes), $encoder, $width, SiteImages::heightFor($name, $width), $path);
                    $rows[] = [basename($path), number_format($size / 1024, 1).' KB'];
                }
            }
        }

        $og = File::get(SiteImages::sourcePath(SiteImages::OG_SOURCE));
        $size = $this->write($manager->decode($og), new JpegEncoder(quality: 80, progressive: true, strip: true), 1200, 630, $root.'/'.SiteImages::OG_IMAGE);
        $rows[] = [basename(SiteImages::OG_IMAGE), number_format($size / 1024, 1).' KB'];

        $size = $this->writeGrain($root.'/'.SiteImages::GRAIN_IMAGE);
        $rows[] = [basename(SiteImages::GRAIN_IMAGE), number_format($size / 1024, 1).' KB'];

        $grain = (string) $manager->decode(File::get($root.'/'.SiteImages::GRAIN_IMAGE))->encode(new AvifEncoder(quality: $quality['avif'], strip: true));
        File::put($root.'/'.SiteImages::GRAIN_AVIF, $grain);
        $rows[] = [basename(SiteImages::GRAIN_AVIF), number_format(strlen($grain) / 1024, 1).' KB'];

        $this->table(['File', 'Size'], $rows);
        $this->info(count($rows).' files written under '.$root.'.');

        return self::SUCCESS;
    }

    /**
     * 128×128 seeded monochrome noise (white and black specks at low alpha) for the film-grain overlay. The fixed seed
     * keeps the committed PNG identical across rebuilds.
     */
    private function writeGrain(string $path): int
    {
        mt_srand(7201);
        // A 5-colour palette keeps the PNG at a few KB: transparent, and white or black specks at two strengths.
        $tile = imagecreate(128, 128);
        $palette = [
            imagecolorallocatealpha($tile, 0, 0, 0, 127),
            imagecolorallocatealpha($tile, 255, 255, 255, 70),
            imagecolorallocatealpha($tile, 255, 255, 255, 100),
            imagecolorallocatealpha($tile, 0, 0, 0, 70),
            imagecolorallocatealpha($tile, 0, 0, 0, 100),
        ];
        imagecolortransparent($tile, $palette[0]);

        for ($x = 0; $x < 128; $x++) {
            for ($y = 0; $y < 128; $y++) {
                $roll = mt_rand(0, 9);
                imagesetpixel($tile, $x, $y, $palette[$roll < 6 ? 0 : $roll - 5]);
            }
        }

        ob_start();
        imagepng($tile, null, 9);
        $png = (string) ob_get_clean();
        mt_srand();

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $png);

        return strlen($png);
    }

    /**
     * Centre-crop to the target aspect ratio, resize and encode. Returns the file size in bytes.
     */
    private function write(ImageInterface $image, EncoderInterface $encoder, int $width, int $height, string $path): int
    {
        $encoded = (string) $image->orient()->cover($width, $height)->encode($encoder);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $encoded);

        return strlen($encoded);
    }
}
