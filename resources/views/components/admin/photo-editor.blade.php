@props(['name', 'label', 'id' => null, 'currentUrl' => null, 'hint' => null, 'maxKilobytes', 'targetWidth' => null, 'multiple' => false, 'removable' => true])

@php($id ??= $name)

<div
    x-data="photoEditor({ maxBytes: {{ $maxKilobytes * 1024 }}, targetWidth: @js($targetWidth) })"
    {{ $attributes->class('min-w-0 space-y-2') }}
>
    <label for="{{ $id }}" class="block text-sm font-medium text-ink-900">{{ $label }}</label>

    @if ($currentUrl)
        <div class="flex items-center gap-3">
            <img src="{{ $currentUrl }}" alt="Current {{ strtolower($label) }}" class="size-16 rounded-lg border border-sand-200 bg-sand-50 object-contain">
            @if ($removable)
                <label class="flex items-center gap-2 text-sm text-ink-700">
                    <input type="hidden" name="remove_{{ $name }}" value="0">
                    <input type="checkbox" name="remove_{{ $name }}" value="1" x-ref="removeCurrent" class="size-4 rounded border-sand-300 accent-maroon-700">
                    Remove current image
                </label>
            @endif
        </div>
    @endif

    <input type="file" id="{{ $id }}" name="{{ $name }}" accept="image/jpeg,image/png,image/webp" x-ref="fileInput"
        x-on:change="if ($refs.removeCurrent) $refs.removeCurrent.checked = false; choose($el)"
        x-bind:disabled="preparing"
        @if ($multiple) multiple required @endif
        aria-describedby="{{ $id }}-hint"
        class="block w-full min-w-0 text-sm text-ink-700 file:me-3 file:h-9 file:rounded-lg file:border-0 file:bg-sand-100 file:px-3 file:font-medium hover:file:bg-sand-200">

    <p id="{{ $id }}-hint" class="text-xs text-ink-500">
        {{ $hint }} JPG, PNG or WebP. Up to {{ $maxKilobytes / 1024 }} MB per prepared photo.
    </p>
    <p x-cloak x-show="preparing" class="text-sm text-ink-700" role="status">Preparing photos…</p>
    <p x-cloak x-show="error" x-text="error" class="text-sm text-danger-700" role="alert"></p>

    <ul x-cloak x-show="photos.length" class="space-y-2">
        <template x-for="(photo, index) in photos" :key="photo.id">
            <li class="flex flex-wrap items-center gap-2 rounded-xl border border-sand-200 bg-white p-2 sm:flex-nowrap">
                <img x-bind:src="photo.url" alt="" class="size-12 shrink-0 rounded-md bg-sand-50 object-contain">
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium" x-text="photo.original.name"></p>
                    <p class="text-xs text-ink-500" x-text="sizeLabel(photo.file.size)" aria-live="polite"></p>
                    <p x-show="tooLarge(photo.file)" class="text-xs text-danger-700">Resize or compress this photo before saving.</p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <button type="button" x-on:click="editPhoto(index)" x-bind:disabled="preparing" class="rounded-lg bg-sand-100 px-3 py-2 text-sm font-medium hover:bg-sand-200">Edit photo</button>
                    <button type="button" x-on:click="removePhoto(index)" x-bind:disabled="preparing" x-bind:aria-label="'Remove ' + photo.original.name" class="grid size-9 place-items-center rounded-lg text-danger-700 hover:bg-danger-50">
                        <x-icon name="trash" class="size-4" />
                    </button>
                </div>
            </li>
        </template>
    </ul>

    @unless ($multiple)
        @error($name)
            <p class="text-sm font-medium text-danger-700" role="alert">{{ $message }}</p>
        @enderror
    @endunless

    <dialog x-ref="editor" x-on:cancel.prevent="closeEditor()" aria-labelledby="{{ $id }}-editor-title"
        class="fixed inset-0 m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-3xl overflow-auto overscroll-contain rounded-2xl border border-sand-200 bg-white p-0 text-ink-900 shadow-xl backdrop:bg-ink-900/55">
        <div class="flex items-start justify-between gap-3 border-b border-sand-200 px-4 py-4 sm:px-6">
            <div class="min-w-0">
                <h2 id="{{ $id }}-editor-title" class="text-lg font-semibold">Edit photo</h2>
                <p x-text="photos[activeIndex]?.original.name ?? ''" class="truncate text-sm text-ink-500"></p>
            </div>
            <button type="button" x-on:click="closeEditor()" x-bind:disabled="saving" aria-label="Close photo editor" class="grid size-10 shrink-0 place-items-center rounded-lg hover:bg-sand-100">
                <x-icon name="close" class="size-5" />
            </button>
        </div>

        <div class="grid gap-4 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_14rem] sm:px-6">
            <div class="grid min-h-36 place-items-center overflow-hidden rounded-xl bg-sand-50 p-2">
                <canvas x-ref="previewCanvas" x-show="bitmap" role="img" aria-label="Preview of the edited photo" class="max-h-[40dvh] max-w-full object-contain"></canvas>
                <p x-show="!bitmap && saving" class="text-sm text-ink-500" role="status">Opening photo…</p>
            </div>
            <fieldset x-bind:disabled="saving || !bitmap" class="min-w-0 space-y-3">
                <div class="flex gap-2">
                    <button type="button" x-on:click="rotate(-90)" class="flex-1 rounded-lg border border-sand-300 px-2 py-2 text-sm hover:bg-sand-50">Rotate left</button>
                    <button type="button" x-on:click="rotate(90)" class="flex-1 rounded-lg border border-sand-300 px-2 py-2 text-sm hover:bg-sand-50">Rotate right</button>
                </div>
                <label class="block text-sm font-medium">Crop from center
                    <select x-model="ratio" x-on:change="drawPreview()" class="mt-1 block w-full rounded-lg border border-sand-300 bg-white px-2 py-2">
                        <option value="">Full photo</option>
                        <option value="1">Square (1:1)</option>
                        <option value="0.8">Portrait (4:5)</option>
                        <option value="1.7777777777777777">Wide (16:9)</option>
                    </select>
                </label>
                <label class="block text-sm font-medium">Output size
                    <select x-model="longestSide" x-on:change="drawPreview()" class="mt-1 block w-full rounded-lg border border-sand-300 bg-white px-2 py-2">
                        @if ($targetWidth)
                            <option value="optimized">Optimize for this field</option>
                        @endif
                        <option value="">Full size</option>
                        <option value="3200">Up to 3200 px</option>
                        <option value="1920">Up to 1920 px</option>
                        <option value="1080">Up to 1080 px</option>
                        <option value="800">Up to 800 px</option>
                    </select>
                </label>
                <label class="block text-sm font-medium">Image quality <span class="tabular-nums text-ink-500" x-text="quality + '%'"></span>
                    <input type="range" min="45" max="100" step="5" x-model.number="quality" class="block w-full accent-maroon-700">
                </label>
                <p class="text-xs text-ink-500">Lower quality usually means a smaller file.</p>
                <p x-text="dimensions" class="text-sm tabular-nums text-ink-700" role="status"></p>
            </fieldset>
        </div>

        <p x-show="editorError" x-text="editorError" class="px-4 pb-3 text-sm text-danger-700 sm:px-6" role="alert"></p>
        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-sand-200 px-4 py-3 sm:px-6">
            <button type="button" x-on:click="resetEdits()" x-bind:disabled="saving || !bitmap" class="me-auto rounded-lg px-2 py-2 text-sm font-medium text-ink-700 hover:bg-sand-100">Reset</button>
            <x-admin.button type="button" variant="secondary" x-on:click="closeEditor()" x-bind:disabled="saving">Cancel</x-admin.button>
            <x-admin.button type="button" x-on:click="applyEdits()" x-bind:disabled="saving || !bitmap">Use edited photo</x-admin.button>
        </div>
    </dialog>
</div>
