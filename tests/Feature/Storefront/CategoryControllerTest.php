<?php

use App\Models\Category;

it('lists every visible category and groups subcategories in display order', function () {
    Category::factory()->count(5)->create(['sort_order' => 0]);
    $evening = Category::factory()->create(['name_en' => 'Evening wear', 'sort_order' => 10]);
    $casual = Category::factory()->create(['name_en' => 'Casual wear', 'sort_order' => 20]);
    $lace = Category::factory()->childOf($evening)->create(['name_en' => 'Lace & embroidery', 'sort_order' => 10]);
    Category::factory()->childOf($evening)->create(['name_en' => 'Satin pieces', 'sort_order' => 20]);
    Category::factory()->childOf($evening)->hidden()->create(['name_en' => 'Hidden section']);
    $hidden = Category::factory()->hidden()->create(['name_en' => 'Hidden range']);
    Category::factory()->childOf($hidden)->create(['name_en' => 'Child of hidden range']);

    $this->get('/en/categories')
        ->assertOk()
        ->assertSeeTextInOrder(['Evening wear', 'Lace & embroidery', 'Satin pieces', 'Casual wear'])
        ->assertSeeHtml('href="'.route('category.show', ['locale' => 'en', 'category' => $lace]).'"')
        ->assertSeeHtml('href="'.route('category.show', ['locale' => 'en', 'category' => $casual]).'"')
        ->assertDontSeeText('Hidden section')
        ->assertDontSeeText('Hidden range')
        ->assertDontSeeText('Child of hidden range');
});

it('links to the Arabic category listing from the Arabic directory', function () {
    $category = Category::factory()->create(['name_en' => 'Evening wear', 'name_ar' => 'أزياء السهرة']);

    $this->get('/ar/categories')
        ->assertOk()
        ->assertSeeHtml('lang="ar" dir="rtl"')
        ->assertSeeText('أزياء السهرة')
        ->assertSeeHtml('href="'.route('category.show', ['locale' => 'ar', 'category' => $category]).'"')
        ->assertDontSeeText('Evening wear');
});

it('offers a link to the shop when there are no visible categories', function () {
    $this->get('/en/categories')
        ->assertOk()
        ->assertSeeText('No categories are available yet.')
        ->assertSeeHtml('href="'.route('shop', ['locale' => 'en']).'"');
});

it('lists products from the category and its sub-categories', function () {
    $women = Category::factory()->create(['slug' => 'women', 'name_en' => 'Women']);
    $kaftans = Category::factory()->childOf($women)->create(['name_en' => 'Kaftans']);
    listedProduct(['name_en' => 'Women jelabiya', 'category_id' => $women->id]);
    listedProduct(['name_en' => 'Embroidered kaftan', 'category_id' => $kaftans->id]);
    listedProduct(['name_en' => 'Men jelabiya']);

    $this->get(route('category.show', ['locale' => 'en', 'category' => 'women']))
        ->assertOk()
        ->assertSee('Women jelabiya')
        ->assertSee('Embroidered kaftan')
        ->assertDontSee('Men jelabiya');
});

it('shows the category name in the shopper’s language', function () {
    $women = Category::factory()->create(['slug' => 'women', 'name_en' => 'Women', 'name_ar' => 'نساء']);

    $this->get(route('category.show', ['locale' => 'ar', 'category' => $women]))
        ->assertOk()
        ->assertSee('<h1 class="font-display text-3xl sm:text-4xl">نساء</h1>', false);
});

it('returns 404 for hidden categories', function (Closure $makeCategory) {
    $category = $makeCategory();

    $this->get(route('category.show', ['locale' => 'en', 'category' => $category]))->assertNotFound();
})->with([
    'hidden category' => fn () => Category::factory()->hidden()->create(),
    'under a hidden parent' => fn () => Category::factory()->childOf(Category::factory()->hidden()->create())->create(),
]);

it('returns 404 for a category that does not exist', function () {
    $this->get('/en/category/nothing-here')->assertNotFound();
});
