<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login_from_the_admin_dashboard(): void
    {
        // The route group's `auth` middleware runs before the `admin`
        // middleware, so a guest is sent to the login page, not home.
        $response = $this->get('/admin');

        $response->assertRedirect(route('login'));
    }

    public function test_a_logged_in_non_admin_is_redirected_away_from_the_admin_dashboard(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $response = $this->actingAs($user)->get('/admin');

        $response->assertRedirect(route('home'));
    }

    public function test_an_admin_can_view_the_admin_dashboard(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
    }

    public function test_a_guest_is_redirected_to_login_from_the_admin_products_list(): void
    {
        $response = $this->get('/admin/products');

        $response->assertRedirect(route('login'));
    }

    public function test_a_non_admin_cannot_reach_admin_orders(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $response = $this->actingAs($user)->get('/admin/orders');

        $response->assertRedirect(route('home'));
    }

    public function test_an_admin_can_reach_admin_orders(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)->get('/admin/orders');

        $response->assertOk();
    }
}
