<?php

use App\Mcp\Servers\FaPer3Server;
use App\Mcp\Tools\GetPost;
use App\Mcp\Tools\ListPosts;
use App\Models\Comment;
use App\Models\FollowerSnapshot;
use App\Models\Post;
use App\Models\PostInsight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** Insights delle piattaforme (sotto-piano F) in dashboard, pagina post e MCP. */
function insightsUser(): User
{
    $admin = User::factory()->create(['parent_id' => null]);

    return User::factory()->create(['parent_id' => $admin->id]);
}

function insightsPost(User $owner, string $publishedAt, array $channels): Post
{
    return Post::factory()->create([
        'user_id' => $owner->id,
        'created_by_user_id' => $owner->id,
        'published' => '1',
        'published_at' => $publishedAt,
        'channels' => collect($channels)->mapWithKeys(fn ($id, $ch) => [$ch => ['on' => true, 'id' => $id]])->all(),
    ]);
}

function dashboardProps(User $viewer, array $query = []): array
{
    $props = null;
    test()->actingAs($viewer)->get(route('dashboard', $query))
        ->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

    return $props;
}

it('sums views and reach by publish date, per channel and in the series', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();

    $a = insightsPost($user, '2026-11-03 10:00:00', ['facebook' => '1_1', 'instagram' => '9']);
    $b = insightsPost($user, '2026-11-05 10:00:00', ['facebook' => '1_2']);
    $old = insightsPost($user, '2026-10-28 10:00:00', ['facebook' => '1_3']); // periodo precedente

    PostInsight::factory()->for($a)->create(['channel' => 'facebook', 'views' => 300, 'reach' => 200]);
    PostInsight::factory()->for($a)->create(['channel' => 'instagram', 'views' => 100, 'reach' => null]);
    PostInsight::factory()->for($b)->create(['channel' => 'facebook', 'views' => 100, 'reach' => 50]);
    PostInsight::factory()->for($old)->create(['channel' => 'facebook', 'views' => 250, 'reach' => 10]);

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10'])['metrics'];

    expect($m['stats']['views']['value'])->toBe(500)
        ->and($m['stats']['views']['trend'])->toBe(100) // 500 contro 250
        ->and(array_sum($m['stats']['views']['spark']))->toBe(500)
        ->and($m['stats']['reach']['value'])->toBe(250) // il null di Instagram non conta
        ->and(collect($m['series'])->sum('views'))->toBe(500)
        ->and(collect($m['series'])->firstWhere('label', '3 nov')['views'])->toBe(400);

    $fb = collect($m['channels'])->firstWhere('id', 'facebook');
    $ig = collect($m['channels'])->firstWhere('id', 'instagram');
    $li = collect($m['channels'])->firstWhere('id', 'linkedin');

    expect($fb['views'])->toBe(400)
        ->and($fb['views_per_post'])->toBe(200)
        ->and($ig['reach'])->toBeNull()
        ->and($li['views'])->toBeNull()
        ->and($li['views_per_post'])->toBeNull();
});

it('reports views as not available (null) when nothing was read yet', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();
    insightsPost($user, '2026-11-03 10:00:00', ['facebook' => '1_1']);

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10'])['metrics'];

    expect($m['stats']['views']['value'])->toBeNull()
        ->and($m['stats']['views']['trend'])->toBeNull()
        ->and($m['stats']['posts']['value'])->toBe(1);
});

it('shows latest followers and the change over the period, skipping failed reads', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();
    $stranger = insightsUser();

    $snap = fn (User $u, string $ch, string $date, ?int $n) => FollowerSnapshot::factory()
        ->create(['user_id' => $u->id, 'channel' => $ch, 'date' => $date, 'followers' => $n]);

    $snap($user, 'facebook', '2026-10-31', 1000); // prima del periodo: base del delta
    $snap($user, 'facebook', '2026-11-05', 1040);
    $snap($user, 'facebook', '2026-11-09', 1050);
    $snap($user, 'facebook', '2026-11-10', null); // lettura fallita: ignorata
    $snap($user, 'facebook', '2026-11-12', 2000); // dopo il periodo
    $snap($user, 'linkedin', '2026-11-04', 200); // nessun dato prima: base = primo del periodo
    $snap($user, 'linkedin', '2026-11-08', 212);
    $snap($stranger, 'facebook', '2026-11-09', 99999); // altro account, non visibile

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10'])['metrics'];
    $ch = collect($m['channels'])->keyBy('id');

    expect($ch['facebook']['followers'])->toBe(1050)
        ->and($ch['facebook']['followers_delta'])->toBe(50)
        ->and($ch['linkedin']['followers'])->toBe(212)
        ->and($ch['linkedin']['followers_delta'])->toBe(12)
        ->and($ch['instagram']['followers'])->toBeNull();
});

it('adds views to recent posts and insights to the post page and get_post', function () {
    $user = insightsUser();
    $post = insightsPost($user, now()->subDay()->toDateTimeString(), ['facebook' => '1_1', 'linkedin' => 'urn:li:share:1']);
    PostInsight::factory()->for($post)->create(['channel' => 'facebook', 'views' => 120, 'saves' => null]);
    PostInsight::factory()->for($post)->create(['channel' => 'linkedin', 'views' => 30, 'clicks' => 4]);

    $recent = collect(dashboardProps($user)['recentPosts'])->firstWhere('id', $post->id);
    expect($recent['insights']['views'])->toBe(150);

    $this->actingAs($user)->get(route('posts.show', $post))
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.insightsByChannel.facebook.views', 120)
            ->where('post.insightsByChannel.facebook.saves', null)
            ->where('post.insightsByChannel.linkedin.clicks', 4));

    FaPer3Server::actingAs(withMcp($user))->tool(GetPost::class, ['post_id' => $post->id])
        ->assertOk()
        ->assertSee(['"insights"', '"clicks":4']);
});

it('summarizes insights for the post list activity cell and list_posts', function () {
    $user = insightsUser();
    $read = insightsPost($user, now()->subDays(2)->toDateTimeString(), ['facebook' => '1_1', 'instagram' => '9']);
    $unread = insightsPost($user, now()->subDay()->toDateTimeString(), ['facebook' => '1_2']);
    PostInsight::factory()->for($read)->create(['channel' => 'facebook', 'views' => 300, 'reach' => 200, 'reactions' => 10, 'shares' => 2]);
    PostInsight::factory()->for($read)->create(['channel' => 'instagram', 'views' => 100, 'reach' => null, 'reactions' => 5, 'shares' => 0]);

    $rows = null;
    $this->actingAs($user)->get(route('posts'))
        ->assertInertia(function (Assert $page) use (&$rows) {
            $rows = collect($page->toArray()['props']['posts']['data'])->keyBy('id');
        });

    expect($rows[$read->id]['insights'])->toMatchArray([
        'views' => 400,
        'reach' => 200, // il null di Instagram non conta
        'reactions' => 15,
        'shares' => 2,
        'channels' => ['facebook' => ['views' => 300, 'reach' => 200], 'instagram' => ['views' => 100, 'reach' => null]],
    ])->and($rows[$unread->id]['insights'])->toBeNull();

    FaPer3Server::actingAs(withMcp($user))->tool(ListPosts::class)
        ->assertOk()
        ->assertSee(['"insights"', '"views":400']);
});

it('sums reactions in stats, series and per channel, null when no platform gives them', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();
    $a = insightsPost($user, '2026-11-03 10:00:00', ['facebook' => '1_1', 'linkedin' => 'urn:li:share:1']);
    PostInsight::factory()->for($a)->create(['channel' => 'facebook', 'reactions' => 40]);
    PostInsight::factory()->for($a)->create(['channel' => 'linkedin', 'reactions' => 2]);

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10'])['metrics'];
    $ch = collect($m['channels'])->keyBy('id');

    expect($m['stats']['reactions']['value'])->toBe(42)
        ->and(collect($m['series'])->sum('reactions'))->toBe(42)
        ->and($ch['facebook']['reactions'])->toBe(40)
        ->and($ch['instagram']['reactions'])->toBeNull()
        ->and($ch['newsletter']['reactions'])->toBeNull();
});

it('narrows the whole dashboard to the channel filter', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();
    $a = insightsPost($user, '2026-11-03 10:00:00', ['facebook' => '1_1', 'instagram' => '9']);
    $b = insightsPost($user, '2026-11-05 10:00:00', ['linkedin' => 'urn:li:share:1']);
    PostInsight::factory()->for($a)->create(['channel' => 'facebook', 'views' => 300, 'reactions' => 10]);
    PostInsight::factory()->for($a)->create(['channel' => 'instagram', 'views' => 100, 'reactions' => 5]);
    Comment::factory()->create(['post_id' => $a->id, 'channel' => 'facebook', 'message_created_time' => '2026-11-04 10:00:00']);
    Comment::factory()->create(['post_id' => $a->id, 'channel' => 'instagram', 'message_created_time' => '2026-11-04 11:00:00']);
    FollowerSnapshot::factory()->create(['user_id' => $user->id, 'channel' => 'facebook', 'date' => '2026-11-09', 'followers' => 1000]);
    FollowerSnapshot::factory()->create(['user_id' => $user->id, 'channel' => 'instagram', 'date' => '2026-11-09', 'followers' => 50]);

    $props = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10', 'channel' => 'facebook']);
    $m = $props['metrics'];

    expect($m['channel'])->toBe('facebook')
        ->and($m['stats']['posts']['value'])->toBe(1)
        ->and($m['stats']['outputs']['value'])->toBe(1)
        ->and($m['stats']['views']['value'])->toBe(300)
        ->and($m['stats']['reactions']['value'])->toBe(10)
        ->and($m['stats']['comments']['value'])->toBe(1)
        ->and($m['stats']['followers']['value'])->toBe(1000)
        ->and(collect($m['series'])->sum('views'))->toBe(300)
        ->and(collect($m['series'])->sum('posts'))->toBe(1)
        ->and(collect($m['channels'])->pluck('id')->all())->toBe(['facebook'])
        ->and($m)->not->toHaveKey('series_by_channel')
        ->and(collect($props['recentPosts'])->pluck('id')->all())->toBe([$a->id]);

    // Canale sconosciuto = tutti i canali.
    $all = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10', 'channel' => 'myspace']);
    expect($all['metrics']['channel'])->toBeNull()
        ->and($all['metrics']['stats']['posts']['value'])->toBe(2)
        ->and($all['metrics']['stats']['views']['value'])->toBe(400)
        ->and($all['metrics']['channels'])->toHaveCount(5)
        ->and($all['recentPosts'])->toHaveCount(2);
});

it('filters by channel also when there are no follower snapshots', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();
    insightsPost($user, '2026-11-03 10:00:00', ['instagram' => '9']);

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10', 'channel' => 'instagram'])['metrics'];

    expect($m['channel'])->toBe('instagram')
        ->and($m['stats']['posts']['value'])->toBe(1)
        ->and($m['stats']['followers']['value'])->toBeNull();
});

it('counts Mailchimp/Brevo campaigns from their report and list subscribers as followers', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();
    $campaign = Post::factory()->create([
        'user_id' => $user->id, 'created_by_user_id' => $user->id, 'published' => '1',
        'published_at' => '2026-11-03 10:00:00',
        'channels' => ['newsletter' => ['on' => true, 'id' => '58caef8205', 'provider' => 'mailchimp']],
    ]);
    PostInsight::factory()->for($campaign)->create([
        'channel' => 'newsletter', 'views' => 480, 'reach' => 2718, 'clicks' => 19,
        'reactions' => null, 'comments' => null, 'shares' => null,
    ]);
    // Iscritti della lista: valgono questi, non i contatti FaPer3 dello stesso account.
    FollowerSnapshot::factory()->create(['user_id' => $user->id, 'channel' => 'newsletter', 'date' => '2026-10-31', 'followers' => 3100]);
    FollowerSnapshot::factory()->create(['user_id' => $user->id, 'channel' => 'newsletter', 'date' => '2026-11-09', 'followers' => 3169]);
    App\Models\Contact::factory()->count(3)->create(['user_id' => $user->id, 'status' => 'active']);

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10'])['metrics'];
    $nl = collect($m['channels'])->firstWhere('id', 'newsletter');

    expect($nl['views'])->toBe(480)
        ->and($nl['reach'])->toBe(2718)
        ->and($nl['followers'])->toBe(3169)
        ->and($nl['followers_delta'])->toBe(69)
        ->and($m['stats']['views']['value'])->toBe(480);

    $this->travelBack();
    $rows = null;
    $this->actingAs($user)->get(route('posts'))
        ->assertInertia(function (Assert $page) use (&$rows) {
            $rows = collect($page->toArray()['props']['posts']['data'])->keyBy('id');
        });

    // La campagna resta separata dai social nel riepilogo della lista.
    expect($rows[$campaign->id]['insights']['views'])->toBeNull()
        ->and($rows[$campaign->id]['insights']['newsletter'])->toBe(['views' => 480, 'reach' => 2718, 'clicks' => 19]);
});

it('counts WordPress article views and readers from Google Analytics', function () {
    $this->travelTo('2026-11-26 12:00:00');
    $user = insightsUser();

    $p = insightsPost($user, '2026-11-03 10:00:00', ['facebook' => '1_1', 'wordpress' => 4660]);
    PostInsight::factory()->for($p)->create(['channel' => 'facebook', 'views' => 300, 'reach' => 200, 'reactions' => 5]);
    PostInsight::factory()->for($p)->create(['channel' => 'wordpress', 'views' => 11, 'reach' => 6, 'reactions' => null]);

    $m = dashboardProps($user, ['from' => '2026-11-01', 'to' => '2026-11-10'])['metrics'];
    $wp = collect($m['channels'])->firstWhere('id', 'wordpress');

    expect($m['stats']['views']['value'])->toBe(311)
        ->and($m['stats']['reach']['value'])->toBe(206)
        ->and($wp['views'])->toBe(11)
        ->and($wp['reach'])->toBe(6)
        ->and($wp['reactions'])->toBeNull()
        ->and($wp['followers'])->toBeNull();

    $summary = $p->fresh()->insightsSummary();
    expect($summary['views'])->toBe(311)
        ->and($summary['channels']['wordpress'])->toBe(['views' => 11, 'reach' => 6]);
});
