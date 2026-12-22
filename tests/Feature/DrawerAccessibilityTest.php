<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The behaviour itself is JavaScript, which PHPUnit can't run, so these tests
 * pin the markup the behaviour depends on and the script's key behaviours.
 */
class DrawerAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    private function page(): string
    {
        return $this->get('/')->assertOk()->getContent();
    }

    public function test_each_drawer_panel_is_a_labelled_modal_dialog(): void
    {
        $html = $this->page();

        foreach (['sidebar-drawer__panel' => 'aria-label="Menu"', 'search-drawer__panel' => 'aria-label="Search"', 'cart-drawer__panel' => 'aria-labelledby="cart-drawer-title"'] as $class => $label) {
            $this->assertMatchesRegularExpression(
                '/class="'.$class.'"\s+role="dialog"\s+aria-modal="true"\s+'.preg_quote($label, '/').'/',
                $html,
                "{$class} should be a labelled modal dialog"
            );
        }
    }

    public function test_the_cart_dialog_label_points_at_its_heading(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('<h2 id="cart-drawer-title">', $html);
    }

    public function test_toggles_announce_a_dialog_and_their_expanded_state(): void
    {
        $html = $this->page();

        foreach (['menu', 'search', 'cart'] as $name) {
            $this->assertMatchesRegularExpression(
                '/id="'.$name.'-toggle"[^>]*aria-expanded="false"[^>]*aria-haspopup="dialog"[^>]*aria-controls="'.$name.'-drawer"/',
                $html,
                "{$name} toggle attributes"
            );
        }
    }

    public function test_cart_toggle_expanded_state_is_kept_in_sync_by_the_script(): void
    {
        $html = $this->page();

        $this->assertStringContainsString("toggle.setAttribute('aria-expanded', 'true')", $html);
        $this->assertStringContainsString("toggle.setAttribute('aria-expanded', 'false')", $html);
        $this->assertSame(
            2,
            substr_count($html, "if (toggle) { toggle.setAttribute('aria-expanded', 'true'); }"),
            'cart opens (toggle click and add-to-cart form) must both mark the toggle expanded'
        );
    }

    public function test_the_script_closes_the_open_drawer_on_escape_through_its_close_button(): void
    {
        $html = $this->page();

        $this->assertStringContainsString("e.key === 'Escape'", $html);
        $this->assertStringContainsString('d.closeBtn.click()', $html);
        // The three drawers and their close buttons are all registered.
        foreach (['menu-close', 'search-close', 'cart-close'] as $id) {
            $this->assertStringContainsString("close: '{$id}'", $html);
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
    }

    public function test_the_script_traps_tab_focus_and_restores_it_on_close(): void
    {
        $html = $this->page();

        $this->assertStringContainsString("e.key !== 'Tab'", $html);
        $this->assertStringContainsString('e.shiftKey', $html);
        $this->assertStringContainsString('last.focus()', $html);
        $this->assertStringContainsString('first.focus()', $html);
        // Opening remembers the trigger; closing returns to it.
        $this->assertStringContainsString('d.returnTo = ', $html);
        $this->assertStringContainsString('target.focus()', $html);
        // The page behind is made inert while a drawer is open.
        $this->assertStringContainsString("setAttribute('inert', '')", $html);
        $this->assertStringContainsString('header.site-header, main, body > footer', $html);
    }

    public function test_the_inert_selectors_match_real_page_landmarks(): void
    {
        $html = $this->page();

        $this->assertMatchesRegularExpression('/<header class="site-header/', $html);
        $this->assertStringContainsString('<main class="flex-1">', $html);
        $this->assertMatchesRegularExpression('/<body[^>]*>.*\n    <footer class="border-t/s', $html);
        // The cart drawer's own <footer> is inside the dialog, not a body child, so it is never made inert.
        $this->assertStringContainsString('<footer class="cart-drawer__foot"', $html);
    }

    public function test_closed_drawers_stay_out_of_the_tab_order_via_css(): void
    {
        $html = $this->page();

        foreach (['sidebar-drawer', 'search-drawer', 'cart-drawer'] as $class) {
            $this->assertMatchesRegularExpression('/\.'.$class.' \{[^}]*visibility: hidden/', $html);
        }
    }
}
