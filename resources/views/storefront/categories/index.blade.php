<x-store.layout :title="__('All categories')">
    <div class="page-container pt-6 pb-10">
        <x-store.breadcrumbs :items="[[__('Home'), route('home')], [__('All categories'), null]]" />

        <h1 class="mt-4 font-display text-3xl sm:text-4xl">{{ __('All categories') }}</h1>

        @if ($categories->isEmpty())
            <div class="mt-6 rounded-2xl border border-sand-200 bg-white px-5 py-10 text-center">
                <p class="text-ink-500">{{ __('No categories are available yet.') }}</p>
                <x-store.button :href="route('shop')" class="mt-4">{{ __('Shop all') }}</x-store.button>
            </div>
        @else
            <ul class="mt-6 grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($categories as $category)
                    <li class="min-w-0 rounded-2xl border border-sand-200 bg-white p-2">
                        <h2 class="text-base font-semibold">
                            <a href="{{ route('category.show', $category) }}" class="flex min-h-14 items-center gap-3 rounded-xl p-2 hover:bg-sand-50 hover:text-maroon-700">
                                @if ($category->image_path)
                                    <img src="{{ $category->imageUrl('image_path') }}" alt="" width="56" height="56" loading="lazy" class="size-14 shrink-0 rounded-lg bg-sand-100 object-cover">
                                @endif
                                <span class="min-w-0 flex-1 wrap-anywhere">{{ $category->translated('name') }}</span>
                                <x-icon name="chevron-end" class="size-4 shrink-0 text-maroon-700" />
                            </a>
                        </h2>

                        @if ($category->children->isNotEmpty())
                            <ul class="mt-1 border-t border-sand-200 pt-1">
                                @foreach ($category->children as $child)
                                    <li>
                                        <a href="{{ route('category.show', $child) }}" class="flex min-h-11 items-center rounded-xl px-2 py-1.5 text-sm wrap-anywhere text-ink-700 hover:bg-sand-50 hover:text-maroon-700">
                                            {{ $child->translated('name') }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-store.layout>
