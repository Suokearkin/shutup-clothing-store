<?php

namespace Tests\Browser;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The site header is fixed (64px tall) and pages have no top offset of their own,
 * so each page has to leave room for it. This measures where the first heading
 * lands in a real browser; a heading under the header can't be read.
 */
class HeaderOverlapTest extends DuskTestCase
{
    use DatabaseMigrations;

    private const HEADER = 64;

    /** Top edge (px from the top of the page) of the first heading's text in <main>, padding excluded. */
    private function firstHeadingTop(Browser $browser): ?float
    {
        return $browser->script(
            "var h = document.querySelector('main h1, main h2'); if (!h) { return null; }"
            .' var r = document.createRange(); r.selectNodeContents(h);'
            .' return r.getBoundingClientRect().top + window.scrollY;'
        )[0];
    }

    private function assertClearOfHeader(Browser $browser, string $url, string $label): void
    {
        $browser->visit($url)->waitFor('main');
        $top = $this->firstHeadingTop($browser);

        $this->assertNotNull($top, "{$label} has no heading in <main>.");
        $this->assertGreaterThanOrEqual(self::HEADER + 8, $top, "{$label}: the heading starts at {$top}px, under or against the ".self::HEADER.'px header.');
    }

    public function test_page_headings_sit_below_the_fixed_header(): void
    {
        Product::factory()->create(['title' => 'Overlap Tee', 'handle' => 'overlap-tee', 'price' => 30, 'stock' => 5, 'sizes' => ['S'], 'images' => []]);
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user) {
            $browser->resize(1280, 800);

            foreach (['/shop' => 'Shop', '/cart' => 'Empty cart', '/shipping' => 'Shipping', '/terms' => 'Terms',
                '/contact' => 'Contact', '/login' => 'Login', '/register' => 'Register', '/forgot-password' => 'Forgot password'] as $url => $label) {
                $this->assertClearOfHeader($browser, $url, $label);
            }

            // A cart with something in it shows the checkout form instead.
            $browser->visit('/products/overlap-tee')->click('#pdp-form button[type=submit]')->waitFor('.cd__item');
            $this->assertClearOfHeader($browser, '/cart', 'Checkout');

            $browser->loginAs($user);
            $this->assertClearOfHeader($browser, '/account', 'Account');
        });
    }
}
