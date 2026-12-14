<?php

namespace App\View\Composers;

use App\Models\Collection;
use App\Models\Page;
use Illuminate\View\View;

/**
 * Shares the live collections and published pages with the store navigation.
 *
 * Loaded once per request. It is not stored in the cache: the cache refuses to unserialize
 * models (config "cache.serializable_classes"), and the two small queries are cheap.
 */
class StoreNavigationComposer
{
    public function compose(View $view): void
    {
        $view->with('navigation', once(fn (): array => [
            'collections' => Collection::query()->live()->ordered()->get(),
            'pages' => Page::query()->published()->ordered()->get(['id', 'slug', 'title_en', 'title_ar']),
        ]));
    }
}
