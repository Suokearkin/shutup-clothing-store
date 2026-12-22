<?php

namespace Tests\Feature;

use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class NewsletterUnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    private function subscriber(string $email = 'jane@example.com'): Subscriber
    {
        return Subscriber::create(['email' => $email, 'source' => 'footer']);
    }

    public function test_a_valid_link_shows_a_confirmation_without_unsubscribing_yet(): void
    {
        $subscriber = $this->subscriber();

        $this->get($subscriber->unsubscribeUrl())
            ->assertOk()
            ->assertSee('jane@example.com')
            ->assertSee('Yes, unsubscribe me');

        // A mail scanner prefetching the link must not remove anyone.
        $this->assertDatabaseHas('subscribers', ['id' => $subscriber->id]);
    }

    public function test_confirming_removes_the_subscriber_and_shows_a_confirmation(): void
    {
        $subscriber = $this->subscriber();
        $other = $this->subscriber('other@example.com');

        $this->post($subscriber->unsubscribeUrl())
            ->assertOk()
            ->assertSee("You're unsubscribed", false);

        $this->assertDatabaseMissing('subscribers', ['id' => $subscriber->id]);
        $this->assertDatabaseHas('subscribers', ['id' => $other->id]);
    }

    public function test_the_confirmation_form_posts_to_the_same_signed_url(): void
    {
        $subscriber = $this->subscriber();
        $url = $subscriber->unsubscribeUrl();

        $html = $this->get($url)->getContent();
        preg_match('/<form method="POST" action="([^"]*newsletter\/unsubscribe[^"]+)"/', $html, $m);
        $this->assertNotEmpty($m, 'unsubscribe form not found');

        $this->post(html_entity_decode($m[1]))->assertOk();
        $this->assertDatabaseMissing('subscribers', ['id' => $subscriber->id]);
    }

    public function test_a_link_with_no_signature_is_rejected(): void
    {
        $subscriber = $this->subscriber();
        $url = route('newsletter.unsubscribe', ['subscriber' => $subscriber->id]);

        $this->get($url)->assertForbidden();
        $this->post($url)->assertForbidden();
        $this->assertDatabaseHas('subscribers', ['id' => $subscriber->id]);
    }

    public function test_a_tampered_signature_is_rejected(): void
    {
        $subscriber = $this->subscriber();
        $url = $subscriber->unsubscribeUrl();
        $bad = preg_replace('/signature=[0-9a-f]+/', 'signature='.str_repeat('0', 64), $url);

        $this->get($bad)->assertForbidden();
        $this->post($bad)->assertForbidden();
        $this->assertDatabaseHas('subscribers', ['id' => $subscriber->id]);
    }

    public function test_a_signature_cannot_be_reused_for_another_subscriber(): void
    {
        $mine = $this->subscriber('mine@example.com');
        $victim = $this->subscriber('victim@example.com');
        $url = str_replace("/{$mine->id}?", "/{$victim->id}?", $mine->unsubscribeUrl());

        $this->post($url)->assertForbidden();
        $this->assertDatabaseHas('subscribers', ['id' => $victim->id]);
    }

    public function test_the_links_do_not_expire(): void
    {
        $subscriber = $this->subscriber();
        $url = $subscriber->unsubscribeUrl();

        $this->travel(2)->years();

        $this->post($url)->assertOk();
        $this->assertDatabaseMissing('subscribers', ['id' => $subscriber->id]);
    }

    public function test_using_a_valid_link_twice_is_harmless(): void
    {
        $subscriber = $this->subscriber();
        $url = $subscriber->unsubscribeUrl();

        $this->post($url)->assertOk();
        $this->post($url)->assertOk()->assertSee("You're unsubscribed", false);
        $this->get($url)->assertOk()->assertSee("You're unsubscribed", false);
    }

    public function test_a_temporary_signed_link_for_this_route_also_works_until_it_expires(): void
    {
        $subscriber = $this->subscriber();
        $url = URL::temporarySignedRoute('newsletter.unsubscribe', now()->addMinute(), ['subscriber' => $subscriber->id]);

        $this->post($url)->assertOk();
        $this->assertDatabaseMissing('subscribers', ['id' => $subscriber->id]);
    }

    public function test_a_resubscribe_after_unsubscribing_works(): void
    {
        $subscriber = $this->subscriber();
        $this->post($subscriber->unsubscribeUrl())->assertOk();

        $this->post('/newsletter', ['email' => 'jane@example.com'])
            ->assertSessionHas('status', 'Subscribed successfully.');
        $this->assertDatabaseHas('subscribers', ['email' => 'jane@example.com']);
    }

    public function test_the_unsubscribe_routes_are_exempt_from_csrf_for_one_click_posts(): void
    {
        $this->enableCsrf();
        $subscriber = $this->subscriber();

        // No CSRF token, as a mail client's one-click POST would be.
        $this->post($subscriber->unsubscribeUrl())->assertOk();
        $this->assertDatabaseMissing('subscribers', ['id' => $subscriber->id]);

        // Other forms still need one.
        $this->post('/newsletter', ['email' => 'x@example.com'])->assertStatus(419);
    }

    private function enableCsrf(): void
    {
        // CSRF checks are skipped while the app reports the "testing" environment.
        $this->app['env'] = 'local';
    }
}
