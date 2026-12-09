<?php

use App\Enums\ImageFocus;
use App\Enums\ImagePreset;
use App\Services\ImageStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Read the pixel size of a stored image.
 *
 * @return array{int, int}
 */
function storedImageSize(string $path): array
{
    [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($path));

    return [$width, $height];
}

it('scales wide images down to the preset width and keeps the proportions', function () {
    Storage::fake('public');

    $path = app(ImageStore::class)->store(UploadedFile::fake()->image('banner.jpg', 3000, 1000), ImagePreset::CollectionBanner);

    expect(storedImageSize($path))->toBe([1920, 640]);
});

it('does not enlarge small images', function () {
    Storage::fake('public');

    $path = app(ImageStore::class)->store(UploadedFile::fake()->image('small.jpg', 400, 300), ImagePreset::CategoryImage);

    expect(storedImageSize($path))->toBe([400, 300]);
});

it('stores images as WebP in the preset folder', function () {
    Storage::fake('public');

    $path = app(ImageStore::class)->store(UploadedFile::fake()->image('photo.png', 500, 500), ImagePreset::CategoryImage);

    expect($path)->toStartWith('categories/')->toEndWith('.webp');
    expect(Storage::disk('public')->mimeType($path))->toBe('image/webp');
});

it('preserves the full product photo resolution and creates proportional responsive copies', function () {
    Storage::fake('public');
    $photo = UploadedFile::fake()->image('portrait.jpg', 2400, 3200);

    $stored = app(ImageStore::class)->storeProductImage($photo->getRealPath(), 'products/1/abc', ImageFocus::Center);

    expect($stored)->toBe(['widths' => [1200, 800, 400], 'source_extension' => 'jpg']);
    expect(storedImageSize('products/1/abc/1200.webp'))->toBe([1200, 1600]);
    expect(storedImageSize('products/1/abc/800.webp'))->toBe([800, 1067]);
    expect(storedImageSize('products/1/abc/400.webp'))->toBe([400, 534]);
    expect(storedImageSize('products/1/abc/source.jpg'))->toBe([2400, 3200]);
});

it('keeps the entire landscape photo at every responsive width', function () {
    Storage::fake('public');
    $photo = UploadedFile::fake()->image('landscape.jpg', 3000, 2000);

    $stored = app(ImageStore::class)->storeProductImage($photo->getRealPath(), 'products/1/wide', ImageFocus::Center);

    expect($stored['widths'])->toBe([1200, 800, 400]);
    expect(storedImageSize('products/1/wide/1200.webp'))->toBe([1200, 800]);
    expect(storedImageSize('products/1/wide/800.webp'))->toBe([800, 533]);
    expect(storedImageSize('products/1/wide/source.jpg'))->toBe([3000, 2000]);
});

it('skips product widths larger than a small photo', function () {
    Storage::fake('public');
    $photo = UploadedFile::fake()->image('small.jpg', 700, 875);

    $stored = app(ImageStore::class)->storeProductImage($photo->getRealPath(), 'products/1/small', ImageFocus::Top);

    expect($stored['widths'])->toBe([400]);
    Storage::disk('public')->assertMissing('products/1/small/800.webp');
});

it('preserves a tall PNG source while limiting the height of its WebP preview', function () {
    Storage::fake('public');
    $photo = UploadedFile::fake()->image('tall.png', 128, 16500);

    $stored = app(ImageStore::class)->storeProductImage($photo->getRealPath(), 'products/1/tall');

    expect($stored['source_extension'])->toBe('png');
    expect(storedImageSize('products/1/tall/source.png'))->toBe([128, 16500]);
    $width = $stored['widths'][0];
    expect(storedImageSize("products/1/tall/{$width}.webp"))->toBe([$width, 4096]);
});

it('reports a failed write before registering product photo files', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->once()->with('products/1/unwritable/source.jpg', Mockery::type('resource'))->andReturnFalse();
    Storage::shouldReceive('disk')->with('public')->andReturn($disk);
    $photo = UploadedFile::fake()->image('photo.jpg');

    expect(fn () => app(ImageStore::class)->storeProductImage($photo->getRealPath(), 'products/1/unwritable'))
        ->toThrow(RuntimeException::class, 'Could not write product photo');
});

it('keeps the current image when nothing new is submitted', function () {
    $path = app(ImageStore::class)->resolve('categories/current.webp', null, false, ImagePreset::CategoryImage);

    expect($path)->toBe('categories/current.webp');
});

it('clears the image when removal is requested', function () {
    $path = app(ImageStore::class)->resolve('categories/current.webp', null, true, ImagePreset::CategoryImage);

    expect($path)->toBeNull();
});

it('prefers a new upload over the remove checkbox', function () {
    Storage::fake('public');

    $path = app(ImageStore::class)->resolve('categories/current.webp', UploadedFile::fake()->image('new.jpg'), true, ImagePreset::CategoryImage);

    expect($path)->not->toBe('categories/current.webp')->toStartWith('categories/');
});
