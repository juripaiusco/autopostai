<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Filtro per periodo della Lista post (?from=&to=, giorni Y-m-d inclusi).
 */
class PostIndexDateRangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Post $early;
    private Post $mid;
    private Post $late;
    private Post $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['parent_id' => null]);

        $make = fn (array $attrs) => Post::factory()->create(array_merge([
            'user_id' => $this->user->id,
            'created_by_user_id' => $this->user->id,
            'channels' => ['facebook' => ['on' => true]],
            'published' => '1',
        ], $attrs));

        $this->early = $make(['title' => 'Inizio mese', 'published_at' => '2026-11-01 08:00:00']);
        $this->mid = $make(['title' => 'Metà mese', 'published_at' => '2026-11-15 23:30:00']);
        $this->late = $make(['title' => 'Fine mese', 'published_at' => '2026-11-30 10:00:00']);
        $this->draft = $make(['title' => 'Bozza', 'published' => '0', 'published_at' => null]);
    }

    private function page(array $query): array
    {
        $props = [];

        $this->actingAs($this->user)
            ->get(route('posts', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$props) {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    private function ids(array $query): array
    {
        return collect($this->page($query)['posts']['data'])->pluck('id')->sort()->values()->all();
    }

    public function test_range_includes_both_ends(): void
    {
        $this->assertSame(
            [$this->mid->id, $this->late->id],
            $this->ids(['from' => '2026-11-15', 'to' => '2026-11-30']),
        );
    }

    public function test_single_day_range(): void
    {
        $this->assertSame([$this->mid->id], $this->ids(['from' => '2026-11-15', 'to' => '2026-11-15']));
    }

    public function test_open_ended_range_excludes_drafts(): void
    {
        $this->assertSame([$this->mid->id, $this->late->id], $this->ids(['from' => '2026-11-10']));
        $this->assertSame([$this->early->id], $this->ids(['to' => '2026-11-10']));
    }

    public function test_invalid_dates_are_ignored(): void
    {
        $props = $this->page(['from' => '2026-02-30', 'to' => 'domani']);

        $this->assertCount(4, $props['posts']['data']);
        $this->assertNull($props['filters']['from']);
        $this->assertNull($props['filters']['to']);
    }

    public function test_filters_echo_range_and_tab_counts_stay_global(): void
    {
        $props = $this->page(['from' => '2026-11-15', 'to' => '2026-11-15']);

        $this->assertSame('2026-11-15', $props['filters']['from']);
        $this->assertSame('2026-11-15', $props['filters']['to']);
        $this->assertSame(4, $props['counts']['tutti']);
    }

    public function test_range_combines_with_tab_and_search(): void
    {
        $this->assertSame(
            [$this->late->id],
            $this->ids(['filter' => 'pubblicati', 'search' => 'Fine', 'from' => '2026-11-01', 'to' => '2026-11-30']),
        );
    }
}
