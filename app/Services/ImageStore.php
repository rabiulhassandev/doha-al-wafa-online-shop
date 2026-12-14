<?php

namespace App\Services;

use App\Enums\ImageFocus;
use App\Enums\ImagePreset;
use ErrorException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\DriverException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\EncodedImageInterface;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

class ImageStore
{
    private const WEBP_QUALITY = 82;

    private const PREVIEW_MAX_HEIGHT = 4096;

    /**
     * Product photo widths, largest first. Heights retain the original aspect ratio.
     */
    public const PRODUCT_WIDTHS = [1200, 800, 400];

    public function __construct(private readonly ImageManager $images) {}

    /**
     * Re-encode an uploaded image as WebP at the preset's size and store it.
     *
     * Re-encoding also drops metadata, such as a phone's GPS location, and anything that is not image data.
     */
    public function store(UploadedFile $file, ImagePreset $preset): string
    {
        $image = $this->images->decodePath($file->getRealPath());

        $image = $preset->isSquare()
            ? $image->cover($preset->maxWidth(), $preset->maxWidth())
            : $image->scaleDown(width: $preset->maxWidth(), height: self::PREVIEW_MAX_HEIGHT);

        $path = $preset->directory().'/'.Str::random(40).'.webp';

        $this->writePhoto(
            Storage::disk(config('shop.media_disk')),
            $path,
            $image->encode(new WebpEncoder(quality: self::WEBP_QUALITY)),
        );

        return $path;
    }

    /**
     * Store a full-resolution source and proportional WebP copies for browsing.
     *
     * Widths larger than the photo are skipped, so small photos are never enlarged.
     * The legacy focus argument is accepted for existing callers but no cropping is performed.
     * Writes the source using its encoded extension and "{directory}/{width}.webp" previews.
     *
     * @return array{widths: list<int>, source_extension: string}
     */
    public function storeProductImage(string $sourcePath, string $directory, ImageFocus $focus = ImageFocus::Center): array
    {
        $disk = Storage::disk(config('shop.media_disk'));
        $encoder = new WebpEncoder(quality: self::WEBP_QUALITY);

        $image = $this->images->decodePath($sourcePath);
        [$source, $extension] = $this->encodeProductSource($image);
        $this->writePhoto($disk, "{$directory}/source.{$extension}", $source);
        unset($source);

        $image->scaleDown(height: self::PREVIEW_MAX_HEIGHT);
        $previewWidth = $image->width();
        $widths = array_values(array_filter(self::PRODUCT_WIDTHS, fn (int $width): bool => $width <= $previewWidth));
        if ($widths === []) {
            $widths = [$previewWidth];
        }

        $storedWidths = [];

        foreach ($widths as $width) {
            $image->scaleDown(width: $width);
            $this->writePhoto($disk, "{$directory}/{$width}.webp", $image->encode($encoder));
            $storedWidths[] = $width;
        }

        return ['widths' => $storedWidths, 'source_extension' => $extension];
    }

    /** @return array{EncodedImageInterface, string} */
    private function encodeProductSource(ImageInterface $image): array
    {
        if ($image->origin()->mediaType() === 'image/jpeg') {
            return [$image->encode(new JpegEncoder(quality: 95, strip: true)), 'jpg'];
        }

        if ($image->origin()->mediaType() === 'image/webp') {
            try {
                $source = $image->encode(new WebpEncoder(quality: 100, strip: true));
                if ($source->size() > 0) {
                    return [$source, 'webp'];
                }
            } catch (ErrorException|DriverException) {
                // PNG preserves the source's transparency and dimensions if GD cannot re-encode it as WebP.
            }
        }

        return [$image->encode(new PngEncoder(strip: true)), 'png'];
    }

    private function writePhoto(Filesystem $disk, string $path, EncodedImageInterface $image): void
    {
        if ($image->size() === 0 || ! $disk->put($path, $image->toStream())) {
            throw new RuntimeException("Could not write photo: {$path}");
        }
    }

    /**
     * Work out an image attribute's new value from a submitted form.
     *
     * A new upload wins over the remove checkbox. Models delete replaced files themselves.
     */
    public function resolve(?string $currentPath, ?UploadedFile $upload, bool $remove, ImagePreset $preset): ?string
    {
        return match (true) {
            $upload !== null => $this->store($upload, $preset),
            $remove => null,
            default => $currentPath,
        };
    }
}
