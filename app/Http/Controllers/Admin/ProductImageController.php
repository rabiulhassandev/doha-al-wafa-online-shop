<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ImageFocus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductImageRequest;
use App\Models\Product;
use App\Models\ProductColor;
use App\Models\ProductImage;
use App\Services\ImageStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductImageController extends Controller
{
    /**
     * Upload photos for a product color.
     *
     * The admin page sends one original photo per request and asks for JSON;
     * a plain form post with several photos also works.
     */
    public function store(ProductImageRequest $request, Product $product, ProductColor $color, ImageStore $images): JsonResponse|RedirectResponse
    {
        $focus = $request->enum('focus', ImageFocus::class) ?? ImageFocus::Center;
        /** @var list<UploadedFile> $files */
        $files = $request->file('images');
        $directories = [];
        $photos = [];

        try {
            foreach ($files as $file) {
                $directory = "products/{$product->id}/".Str::lower(Str::random(24));
                $directories[] = $directory;
                $photos[] = [
                    'directory' => $directory,
                    ...$images->storeProductImage($file->getRealPath(), $directory),
                    'focus' => $focus,
                ];
            }

            DB::transaction(function () use ($color, $photos): void {
                $gallery = ProductColor::query()->lockForUpdate()->findOrFail($color->id);

                if ($gallery->images()->count() + count($photos) > ProductImageRequest::MAX_IMAGES_PER_COLOR) {
                    throw ValidationException::withMessages(['images' => 'Each color can have up to '.ProductImageRequest::MAX_IMAGES_PER_COLOR.' photos.']);
                }

                $sortOrder = (int) $gallery->images()->max('sort_order');

                foreach ($photos as $photo) {
                    $gallery->images()->create([...$photo, 'sort_order' => $sortOrder += 10]);
                }
            });
        } catch (Throwable $exception) {
            foreach ($directories as $directory) {
                rescue(fn () => Storage::disk(config('shop.media_disk'))->deleteDirectory($directory));
            }

            if ($exception instanceof ValidationException) {
                throw $exception;
            }

            $reference = (string) Str::uuid();
            Log::error('Product photo upload failed.', [
                'reference' => $reference,
                'product_id' => $product->id,
                'gallery_id' => $color->id,
                'file_sizes' => array_map(fn (UploadedFile $file): int|false => $file->getSize(), $files),
                'exception' => $exception,
            ]);
            $message = "The server could not save the photo. Try again or give store support this reference: {$reference}.";

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'reference' => $reference], 500)
                : redirect()->to(route('admin.products.colors.index', $product)."#color-{$color->id}")->withErrors(['images' => $message]);
        }

        if ($request->expectsJson()) {
            return response()->json(['uploaded' => count($files)], 201);
        }

        return redirect()
            ->to(route('admin.products.colors.index', $product)."#color-{$color->id}")
            ->with('status', count($files) === 1 ? 'The photo was uploaded.' : count($files).' photos were uploaded.');
    }

    /**
     * Delete a photo.
     */
    public function destroy(Product $product, ProductColor $color, ProductImage $image): RedirectResponse
    {
        $image->delete();

        return redirect()
            ->to(route('admin.products.colors.index', $product)."#color-{$color->id}")
            ->with('status', 'The photo was deleted.');
    }
}
