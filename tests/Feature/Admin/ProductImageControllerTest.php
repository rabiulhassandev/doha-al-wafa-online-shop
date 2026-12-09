<?php

use App\Enums\ImageFocus;
use App\Models\ProductColor;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\ImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

describe('store', function () {
    it('accepts a large camera photo above the old file size limit', function () {
        Storage::fake('public');
        $gallery = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$gallery->product, $gallery]), [
                'images' => [UploadedFile::fake()->image('camera.jpg', 6000, 4000)->size(27 * 1024)],
            ])->assertCreated();

        $image = ProductImage::query()->sole();
        $source = getimagesizefromstring(Storage::disk('public')->get($image->directory.'/source.jpg'));
        expect([$source[0], $source[1]])->toBe([6000, 4000]);
    });

    it('rejects photos above the new 30 MB limit', function () {
        Storage::fake('public');
        $gallery = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$gallery->product, $gallery]), [
                'images' => [UploadedFile::fake()->image('camera.jpg')->size(30 * 1024 + 1)],
            ])->assertUnprocessable()->assertJsonValidationErrors(['images.0' => 'Each photo must be 30 MB or smaller.']);

        $this->assertDatabaseCount('product_images', 0);
    });

    it('explains when PHP rejected a photo before the application received it', function (int $error, string $message) {
        $gallery = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$gallery->product, $gallery]), [
                'images' => [new UploadedFile('', 'camera.jpg', 'image/jpeg', $error, test: true)],
            ])->assertUnprocessable()->assertJsonValidationErrors(['images.0' => $message]);
    })->with([
        'server limit' => [UPLOAD_ERR_INI_SIZE, 'The photo exceeds the web server upload limit. Try a smaller file or ask store support to check the limit.'],
        'interrupted' => [UPLOAD_ERR_PARTIAL, 'Only part of the photo reached the server. Check your connection and try again.'],
    ]);

    it('cleans up a failed batch and gives the admin a reference that matches the server log', function () {
        Storage::fake('public');
        Log::spy();
        $gallery = ProductColor::factory()->create();
        $encoded = app(ImageStore::class);
        $this->mock(ImageStore::class, function ($mock) use ($encoded): void {
            $mock->shouldReceive('storeProductImage')->once()->andReturnUsing($encoded->storeProductImage(...));
            $mock->shouldReceive('storeProductImage')->once()->andReturnUsing(function (string $source, string $directory): never {
                Storage::disk('public')->put("{$directory}/source.webp", 'partial');

                throw new RuntimeException('Disk is full');
            });
        });

        $response = $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$gallery->product, $gallery]), [
                'images' => [UploadedFile::fake()->image('first.jpg'), UploadedFile::fake()->image('second.jpg')],
            ])->assertInternalServerError();

        $reference = $response->json('reference');
        expect($response->json('message'))->toContain($reference)->not->toContain('Disk is full');
        Log::shouldHaveReceived('error')->with('Product photo upload failed.', Mockery::on(
            fn (array $context): bool => $context['reference'] === $reference
                && $context['gallery_id'] === $gallery->id
                && $context['exception']->getMessage() === 'Disk is full'
        ))->once();
        $this->assertDatabaseCount('product_images', 0);
        expect(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('accepts an original landscape photo without crop settings and retains its dimensions', function () {
        Storage::fake('public');
        $gallery = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$gallery->product, $gallery]), [
                'images' => [UploadedFile::fake()->image('landscape.png', 3000, 1500)],
            ])->assertCreated();

        $image = ProductImage::query()->sole();
        $source = getimagesizefromstring(Storage::disk('public')->get($image->directory.'/source.png'));
        $preview = getimagesizefromstring(Storage::disk('public')->get($image->directory.'/800.webp'));
        expect([$source[0], $source[1]])->toBe([3000, 1500]);
        expect([$preview[0], $preview[1]])->toBe([800, 400]);
    });

    it('stores an uploaded JPEG source and WebP previews and answers the uploader with JSON', function () {
        Storage::fake('public');
        $productColor = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$productColor->product, $productColor]), [
                'images' => [UploadedFile::fake()->image('navy.jpg', 1600, 2000)],
                'focus' => 'top',
            ])
            ->assertCreated()
            ->assertExactJson(['uploaded' => 1]);

        $image = ProductImage::query()->sole();
        expect($image->product_color_id)->toBe($productColor->id);
        expect($image->widths)->toBe([1200, 800, 400]);
        expect($image->focus)->toBe(ImageFocus::Top);
        expect($image->directory)->toStartWith("products/{$productColor->product_id}/");
        Storage::disk('public')->assertExists([
            "{$image->directory}/source.jpg",
            "{$image->directory}/1200.webp",
            "{$image->directory}/800.webp",
            "{$image->directory}/400.webp",
        ]);
    });

    it('adds new photos after the existing ones', function () {
        Storage::fake('public');
        $productColor = ProductColor::factory()->create();
        ProductImage::factory()->for($productColor)->create(['sort_order' => 40]);

        $this->actingAs(User::factory()->staff()->create())
            ->post(route('admin.products.colors.images.store', [$productColor->product, $productColor]), [
                'images' => [UploadedFile::fake()->image('a.jpg', 800, 1000), UploadedFile::fake()->image('b.jpg', 800, 1000)],
                'focus' => 'center',
            ])
            ->assertSessionHas('status', '2 photos were uploaded.');

        expect($productColor->images()->pluck('sort_order')->all())->toBe([40, 50, 60]);
    });

    it('accepts photos of any resolution and preserves the source dimensions', function (int $width, int $height) {
        Storage::fake('public');
        $productColor = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$productColor->product, $productColor]), [
                'images' => [UploadedFile::fake()->image('photo.jpg', $width, $height)],
                'focus' => 'center',
            ])
            ->assertCreated();

        $image = ProductImage::query()->sole();
        $source = getimagesizefromstring(Storage::disk('public')->get($image->directory.'/source.jpg'));
        expect([$source[0], $source[1]])->toBe([$width, $height]);
        expect($image->widths)->toContain(min($width, 400));
    })->with([
        'single pixel' => [1, 1],
        'small photo' => [300, 300],
        'wide photo' => [4097, 625],
        'tall photo' => [500, 4097],
        'panorama' => [6000, 1],
    ]);

    it('uploads a panorama beyond the WebP limit and exposes the full JPEG in the storefront', function () {
        Storage::fake('public');
        $product = listedProduct();
        $gallery = $product->colors()->firstOrFail();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$product, $gallery]), [
                'images' => [UploadedFile::fake()->image('panorama.jpg', 16500, 64)],
            ])->assertCreated();

        $image = $gallery->images()->reorder()->latest('id')->firstOrFail();
        expect($image->source_extension)->toBe('jpg');
        $source = getimagesizefromstring(Storage::disk('public')->get($image->directory.'/source.jpg'));
        expect([$source[0], $source[1], $source['mime']])->toBe([16500, 64, 'image/jpeg']);

        $this->get(route('products.show', ['locale' => 'en', 'product' => $product]))
            ->assertOk()->assertViewHas('pageData', fn (array $pageData): bool => collect($pageData['colors'][$gallery->color->slug]['images'])->contains('full', $image->sourceUrl()));
    });

    it('stops at twelve photos per color', function () {
        Storage::fake('public');
        $productColor = ProductColor::factory()->create();
        ProductImage::factory()->for($productColor)->count(12)->create();

        $this->actingAs(User::factory()->staff()->create())
            ->postJson(route('admin.products.colors.images.store', [$productColor->product, $productColor]), [
                'images' => [UploadedFile::fake()->image('one-more.jpg', 800, 1000)],
                'focus' => 'center',
            ])
            ->assertJsonValidationErrors(['images' => 'Each color can have up to 12 photos.']);
    });
});

describe('destroy', function () {
    it('deletes the photo and its files', function () {
        Storage::fake('public');
        $image = ProductImage::factory()->create(['directory' => 'products/1/photo']);
        Storage::disk('public')->put('products/1/photo/800.webp', 'photo');
        $productColor = $image->productColor;

        $this->actingAs(User::factory()->staff()->create())
            ->delete(route('admin.products.colors.images.destroy', [$productColor->product, $productColor, $image]))
            ->assertRedirect();

        $this->assertModelMissing($image);
        Storage::disk('public')->assertMissing('products/1/photo/800.webp');
    });

    it('returns 404 for a photo of another color', function () {
        $image = ProductImage::factory()->create();
        $otherColor = ProductColor::factory()->create();

        $this->actingAs(User::factory()->staff()->create())
            ->delete(route('admin.products.colors.images.destroy', [$otherColor->product, $otherColor, $image]))
            ->assertNotFound();

        $this->assertModelExists($image);
    });
});

it('moves a photo earlier so it becomes the cover', function () {
    $productColor = ProductColor::factory()->create();
    $cover = ProductImage::factory()->for($productColor)->create(['sort_order' => 10]);
    $second = ProductImage::factory()->for($productColor)->create(['sort_order' => 20]);

    $this->actingAs(User::factory()->staff()->create())
        ->put(route('admin.products.colors.images.position', [$productColor->product, $productColor, $second]), ['direction' => 'up']);

    expect($productColor->images()->pluck('id')->all())->toBe([$second->id, $cover->id]);
});
