<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Contact;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Dashboard: metriche da dati interni (gli insights delle piattaforme sono in DashboardInsightsTest).
 * Periodo di default: anno corrente (filtro ?from=&to=), variazione sul periodo precedente di pari durata.
 */
class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function published(User $owner, array $channels, int $daysAgo = 5): Post
    {
        return Post::factory()->create([
            'user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'channels' => collect($channels)->mapWithKeys(fn ($id, $ch) => [$ch => ['on' => true, 'id' => $id]])->all(),
            'published' => '1',
            'published_at' => now()->subDays($daysAgo),
        ]);
    }

    private function metrics(User $viewer, array $query = []): array
    {
        $metrics = null;
        $this->actingAs($viewer)->get(route('dashboard', $query))
            ->assertInertia(function (Assert $page) use (&$metrics) {
                $metrics = $page->toArray()['props']['metrics'];
            });

        return $metrics;
    }

    public function test_counts_published_posts_outputs_comments_and_replies(): void
    {
        $admin = User::factory()->create(['parent_id' => null]);
        $user = User::factory()->create(['parent_id' => $admin->id]);

        $post = $this->published($user, ['facebook' => '1_1', 'linkedin' => 'urn:li:share:1']);
        // Bozza e canale acceso ma mai uscito: non contano.
        Post::factory()->create(['user_id' => $user->id, 'created_by_user_id' => $user->id,
            'channels' => ['facebook' => ['on' => true]], 'published' => '0', 'published_at' => null]);

        Comment::factory()->count(3)->create(['post_id' => $post->id, 'channel' => 'facebook',
            'reply_id' => null, 'reply' => null, 'reply_created_time' => null]);
        Comment::factory()->create(['post_id' => $post->id, 'channel' => 'facebook']); // con risposta AI

        $m = $this->metrics($user);

        $this->assertSame(1, $m['stats']['posts']['value']);
        $this->assertSame(2, $m['stats']['outputs']['value']);
        $this->assertSame(4, $m['stats']['comments']['value']);
        $this->assertSame(1, $m['stats']['replies']['value']);

        $facebook = collect($m['channels'])->firstWhere('id', 'facebook');
        $this->assertSame(['id' => 'facebook', 'posts' => 1, 'comments' => 4, 'replies' => 1, 
            'views' => null, 'reach' => null, 'reactions' => null, 'views_per_post' => null, 'followers' => null, 'followers_delta' => null], $facebook);
        $this->assertSame(1, collect($m['channels'])->firstWhere('id', 'linkedin')['posts']);
    }

    public function test_trend_compares_with_previous_period_and_is_null_without_history(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $admin = User::factory()->create(['parent_id' => null]);
        $user = User::factory()->create(['parent_id' => $admin->id]);

        $this->published($user, ['facebook' => '1_1'], 5);
        $this->published($user, ['facebook' => '1_2'], 10);
        $this->published($user, ['facebook' => '1_3'], 400); // anno precedente

        $m = $this->metrics($user);

        $this->assertSame(2, $m['stats']['posts']['value']);
        $this->assertSame(100, $m['stats']['posts']['trend']);
        $this->assertNull($m['stats']['comments']['trend']); // nessun commento prima: niente %
        $this->assertCount(7, $m['stats']['posts']['spark']);
    }

    public function test_default_series_is_monthly_over_this_year(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $admin = User::factory()->create(['parent_id' => null]);
        $user = User::factory()->create(['parent_id' => $admin->id]);
        $this->published($user, ['facebook' => '1_1'], 0);

        $m = $this->metrics($user);

        $this->assertSame('month', $m['granularity']);
        $this->assertCount(12, $m['series']);
        $this->assertSame(['label' => 'Nov', 'title' => 'Novembre 2026', 'posts' => 1, 'comments' => 0, 'views' => 0, 'reactions' => 0], $m['series'][10]);
        $this->assertSame('Gen', $m['series'][0]['label']);
    }

    public function test_series_granularity_follows_period_length(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $user = User::factory()->create(['parent_id' => null]);
        $this->published($user, ['facebook' => '1_1'], 3); // 23 nov

        $daily = $this->metrics($user, ['from' => '2026-11-17', 'to' => '2026-11-26']);
        $this->assertSame('day', $daily['granularity']);
        $this->assertCount(10, $daily['series']);
        $this->assertSame(['label' => '23 nov', 'title' => '23 nov 2026', 'posts' => 1, 'comments' => 0, 'views' => 0, 'reactions' => 0], $daily['series'][6]);

        $weekly = $this->metrics($user, ['from' => '2026-10-01', 'to' => '2026-11-26']); // 57 giorni
        $this->assertSame('week', $weekly['granularity']);
        $this->assertCount(9, $weekly['series']); // 8 settimane piene + 1 giorno
        $this->assertSame('1–7 ott 2026', $weekly['series'][0]['title']);
        $this->assertSame('26 nov 2026', $weekly['series'][8]['title']);
        $this->assertSame(1, array_sum(array_column($weekly['series'], 'posts')));

        $multiYear = $this->metrics($user, ['from' => '2025-12-01', 'to' => '2026-11-30']);
        $this->assertSame(['Dic 25', 'Gen 26'], array_column(array_slice($multiYear['series'], 0, 2), 'label'));
    }

    public function test_newsletter_smtp_is_compared_like_a_social_channel(): void
    {
        $admin = User::factory()->create(['parent_id' => null]);
        $user = User::factory()->create(['parent_id' => $admin->id]);
        // Conteggi per stato scritti dal worker in channels.newsletter.stats:
        // inviate = somma (9), aperte = opened + clicked (3), rimbalzate 1.
        Post::factory()->create([
            'user_id' => $user->id,
            'created_by_user_id' => $user->id,
            'published' => '1',
            'published_at' => now()->subDays(5),
            'channels' => ['newsletter' => ['on' => true, 'id' => 'smtp-1', 'provider' => 'smtp_custom',
                'stats' => ['sent' => 5, 'opened' => 2, 'clicked' => 1, 'bounced' => 1]]],
        ]);
        Contact::factory()->count(2)->create(['user_id' => $user->id, 'status' => 'active']);
        Contact::factory()->create(['user_id' => $user->id, 'status' => 'unsubscribed', 'unsubscribed_at' => now()->subDays(2)]);

        $m = $this->metrics($user);
        $newsletter = collect($m['channels'])->firstWhere('id', 'newsletter');

        $this->assertSame(3, $newsletter['views']);   // email aperte
        $this->assertSame(8, $newsletter['reach']);   // email consegnate (9 − 1)
        $this->assertNull($newsletter['reactions']);
        $this->assertSame(2, $newsletter['followers']); // contatti attivi
        $this->assertSame(1, $newsletter['followers_delta']); // 2 iscritti nel periodo − 1 disiscritto
        $this->assertSame(3, $m['stats']['views']['value']); // la newsletter entra nei totali
        $this->assertSame(2, $m['stats']['followers']['value']);
    }

    public function test_metrics_respect_visibility(): void
    {
        $admin = User::factory()->create(['parent_id' => null]);
        $user = User::factory()->create(['parent_id' => $admin->id]);
        $stranger = User::factory()->create(['parent_id' => $admin->id]);
        $this->published($stranger, ['facebook' => '9_9']);

        $this->assertSame(0, $this->metrics($user)['stats']['posts']['value']);
        $this->assertSame(1, $this->metrics($admin)['stats']['posts']['value']);
    }

    public function test_default_period_is_this_year(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $user = User::factory()->create(['parent_id' => null]);

        $period = $this->metrics($user)['period'];

        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-12-31', 'days' => 365], $period);
        $this->assertSame($period, $this->metrics($user, ['from' => '2026-02-30', 'to' => 'oggi'])['period']);
    }

    public function test_custom_period_counts_only_events_inside_and_compares_with_same_length(): void
    {
        $this->travelTo('2026-11-26 12:00:00');
        $admin = User::factory()->create(['parent_id' => null]);
        $user = User::factory()->create(['parent_id' => $admin->id]);

        $make = fn (string $at, string $id) => Post::factory()->create([
            'user_id' => $user->id, 'created_by_user_id' => $user->id, 'published' => '1', 'published_at' => $at,
            'channels' => ['facebook' => ['on' => true, 'id' => $id]],
        ]);
        $make('2026-11-01 00:30:00', '1');   // dentro (primo giorno)
        $make('2026-11-10 23:30:00', '2');   // dentro (ultimo giorno)
        $make('2026-11-11 08:00:00', '3');   // fuori (dopo)
        $make('2026-10-25 08:00:00', '4');   // periodo precedente (22–31 ott)
        $make('2026-10-21 08:00:00', '5');   // fuori anche dal precedente

        $m = $this->metrics($user, ['from' => '2026-11-10', 'to' => '2026-11-01']); // invertite: si scambiano

        $this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-10', 'days' => 10], $m['period']);
        $this->assertSame(2, $m['stats']['posts']['value']);
        $this->assertSame(100, $m['stats']['posts']['trend']);
        $this->assertSame(2, array_sum($m['stats']['posts']['spark']));
        $this->assertSame(2, collect($m['channels'])->firstWhere('id', 'facebook')['posts']);
        $this->assertSame('day', $m['granularity']); // anche il grafico segue il filtro
        $this->assertCount(10, $m['series']);
    }
}
