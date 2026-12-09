<?php

namespace App\Http\Requests\Admin;

use App\Enums\ImageFocus;
use App\Models\ProductColor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductImageRequest extends FormRequest
{
    public const MAX_IMAGES_PER_COLOR = 12;

    public const MAX_PHOTO_KILOBYTES = 30 * 1024;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:'.self::MAX_IMAGES_PER_COLOR],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_PHOTO_KILOBYTES],
            'focus' => ['sometimes', Rule::enum(ImageFocus::class)],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('images')) {
                    return;
                }

                $total = $this->productColor()->images()->count() + count($this->file('images', []));

                if ($total > self::MAX_IMAGES_PER_COLOR) {
                    $validator->errors()->add('images', 'Each color can have up to '.self::MAX_IMAGES_PER_COLOR.' photos.');
                }
            },
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
            'images.required' => 'Choose at least one photo.',
            'images.*.image' => 'Photos must be JPG, PNG or WebP images.',
            'images.*.mimes' => 'Photos must be JPG, PNG or WebP images.',
            'images.*.max' => 'Each photo must be 30 MB or smaller.',
        ];

        $uploadError = 'The server could not receive the photo. Try again or contact store support.';

        foreach ((array) $this->file('images', []) as $index => $file) {
            if ($file instanceof UploadedFile && ! $file->isValid()) {
                $messages["images.{$index}.uploaded"] = match ($file->getError()) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The photo exceeds the web server upload limit. Try a smaller file or ask store support to check the limit.',
                    UPLOAD_ERR_PARTIAL => 'Only part of the photo reached the server. Check your connection and try again.',
                    UPLOAD_ERR_NO_FILE => 'Choose a photo to upload.',
                    default => $uploadError,
                };
            }
        }

        return [...$messages, 'images.*.uploaded' => $uploadError];
    }

    /**
     * Get the product color receiving the photos.
     */
    private function productColor(): ProductColor
    {
        return $this->route('color');
    }
}
