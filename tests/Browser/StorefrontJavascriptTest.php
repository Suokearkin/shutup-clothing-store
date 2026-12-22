<?php

namespace Tests\Browser;

use App\Models\Product;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Runs the storefront's JavaScript in a real browser: the drawers, the AJAX
 * add-to-cart and the live search. Run with `php artisan dusk`.
 */
class StorefrontJavascriptTest extends DuskTestCase
{
    use DatabaseMigrations;

    private function product(array $attrs = []): Product
    {
        return Product::factory()->create($attrs + [
            'title' => 'Browser Test Tee', 'handle' => 'browser-test-tee',
            'price' => 30, 'stock' => 5, 'sizes' => ['S', 'M'], 'images' => [],
        ]);
    }

    /** Is the drawer showing? (CSS visibility, which is what a user sees.) */
    private function assertDrawerOpen(Browser $browser, string $id, bool $open = true): void
    {
        $browser->waitUsing(5, 100, fn () => $browser->script(
            "return document.getElementById('{$id}').classList.contains('is-open')"
        )[0] === $open, "#{$id} should be ".($open ? 'open' : 'closed'));
    }

    /** Raw text of an element; the page's CSS uppercases titles, which textual assertions would see. */
    private function textContent(Browser $browser, string $id): string
    {
        return (string) $browser->script("return document.getElementById('{$id}').textContent")[0];
    }

    private function activeElementId(Browser $browser): ?string
    {
        return $browser->script('return document.activeElement && document.activeElement.id')[0];
    }

    public function test_menu_drawer_opens_traps_focus_and_closes_with_escape(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/shop')->click('#menu-toggle');
            $this->assertDrawerOpen($browser, 'menu-drawer');
            $browser->waitUsing(5, 100, fn () => $browser->attribute('#menu-toggle', 'aria-expanded') === 'true');

            // Focus moves into the dialog and stays there while tabbing.
            for ($i = 0; $i < 12; $i++) {
                $browser->keys('', WebDriverKeys::TAB);
                $inside = $browser->script("return !!document.activeElement.closest('#menu-drawer')")[0];
                $this->assertTrue($inside, 'Focus escaped the menu drawer on Tab #'.($i + 1));
            }

            $browser->keys('', WebDriverKeys::ESCAPE);
            $this->assertDrawerOpen($browser, 'menu-drawer', false);

            // ...and goes back to the button that opened it.
            $this->assertSame('menu-toggle', $this->activeElementId($browser));
            $this->assertSame('false', $browser->attribute('#menu-toggle', 'aria-expanded'));
        });
    }

    public function test_search_drawer_focuses_the_input_and_closes_with_escape_and_overlay(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/shop')->click('#search-toggle');
            $this->assertDrawerOpen($browser, 'search-drawer');
            $browser->waitUsing(5, 100, fn () => $this->activeElementId($browser) === 'search-input');

            $browser->keys('#search-input', WebDriverKeys::ESCAPE);
            $this->assertDrawerOpen($browser, 'search-drawer', false);
            $this->assertSame('search-toggle', $this->activeElementId($browser));

            $browser->click('#search-toggle');
            $this->assertDrawerOpen($browser, 'search-drawer');
            $browser->click('#search-close');
            $this->assertDrawerOpen($browser, 'search-drawer', false);
        });
    }

    public function test_cart_drawer_opens_shows_empty_state_and_closes_with_escape(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/shop')->click('#cart-toggle');
            $this->assertDrawerOpen($browser, 'cart-drawer');
            $browser->waitForText('Your cart is empty.');

            $browser->keys('', WebDriverKeys::ESCAPE);
            $this->assertDrawerOpen($browser, 'cart-drawer', false);
            $this->assertSame('cart-toggle', $this->activeElementId($browser));
        });
    }

    public function test_adding_from_the_product_page_updates_the_cart_drawer_via_ajax(): void
    {
        $this->product();

        $this->browse(function (Browser $browser) {
            $browser->visit('/products/browser-test-tee')
                ->click('#pdp-form button[type=submit]')
                ->waitFor('#cart-drawer.is-open')
                ->waitForText('Browser Test Tee', 10, '#cart-drawer-body');

            // Same page, no reload: the URL is unchanged and the count is live.
            $browser->assertPathIs('/products/browser-test-tee')
                ->waitUsing(5, 100, fn () => $this->textContent($browser, 'cart-drawer-count') === '(1)');

            // Quantity buttons in the drawer are AJAX too.
            $browser->click('.cd__qty-btn[aria-label="Increase"]')
                ->waitUsing(5, 100, fn () => $this->textContent($browser, 'cart-drawer-count') === '(2)');
        });
    }

    public function test_a_sold_out_add_shows_an_error_in_the_drawer_instead_of_failing_silently(): void
    {
        $product = $this->product();

        $this->browse(function (Browser $browser) use ($product) {
            $browser->visit('/products/browser-test-tee');

            // The item sells out while the page is open.
            $product->update(['stock' => 0]);

            $browser->click('#pdp-form button[type=submit]')
                ->waitFor('#cart-drawer.is-open')
                ->waitFor('#cart-drawer-body .cd__error')
                ->assertSeeIn('#cart-drawer-body .cd__error', 'sold out');
        });
    }

    public function test_an_unexpected_server_error_is_reported_in_the_drawer(): void
    {
        $this->product();

        $this->browse(function (Browser $browser) {
            $browser->visit('/products/browser-test-tee');

            // Make the endpoint fail the way a dead server would.
            $browser->script("document.getElementById('pdp-form').action = '/cart/add/no-such-product'");

            $browser->click('#pdp-form button[type=submit]')
                ->waitFor('#cart-drawer-body .cd__error')
                ->assertSeeIn('#cart-drawer-body .cd__error', 'Something went wrong');
        });
    }

    public function test_live_search_suggests_products_and_handles_no_results(): void
    {
        $this->product();
        $this->product(['title' => 'Other Hoodie', 'handle' => 'other-hoodie']);

        $this->browse(function (Browser $browser) {
            $browser->visit('/shop')->click('#search-toggle');
            $this->assertDrawerOpen($browser, 'search-drawer');

            $browser->waitUsing(5, 100, fn () => $this->activeElementId($browser) === 'search-input')
                ->keys('#search-input', 'Browser');

            $browser->waitFor('#search-results .search-drawer__result-item', 10);
            $this->assertStringContainsString('Browser Test Tee', $this->textContent($browser, 'search-results'));
            $this->assertStringNotContainsString('Other Hoodie', $this->textContent($browser, 'search-results'));

            // Results link to the product page.
            $browser->click('#search-results .search-drawer__result-item')
                ->waitForLocation('/products/browser-test-tee');

            // A query with no match says so (and the title is escaped, not run as HTML).
            $browser->click('#search-toggle')
                ->waitUsing(5, 100, fn () => $this->activeElementId($browser) === 'search-input')
                ->keys('#search-input', '<b>zzz</b>')
                ->waitUsing(10, 100, fn () => str_contains($this->textContent($browser, 'search-results'), 'No results for'));
            $this->assertStringContainsString('<b>zzz</b>', $this->textContent($browser, 'search-results'));
            $this->assertSame(0, $browser->script("return document.querySelectorAll('#search-results b').length")[0]);
        });
    }

    public function test_clearing_the_search_box_empties_the_results(): void
    {
        $this->product();

        $this->browse(function (Browser $browser) {
            $browser->visit('/shop')->click('#search-toggle')
                ->waitUsing(5, 100, fn () => $this->activeElementId($browser) === 'search-input')
                ->keys('#search-input', 'Browser')
                ->waitFor('#search-results .search-drawer__result-item', 10)
                ->keys('#search-input', ...array_fill(0, 7, WebDriverKeys::BACKSPACE));

            $browser->waitUsing(5, 100, fn () => $browser->script(
                "return document.getElementById('search-results').children.length"
            )[0] === 0);
        });
    }
}
