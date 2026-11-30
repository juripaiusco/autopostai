<?php

use App\Models\FollowerSnapshot;
use App\Models\Post;
use App\Models\PostInsight;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('collega gli insights al post, uno per canale', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create(['user_id' => $user->id, 'created_by_user_id' => $user->id,
        'channels' => ['facebook' => ['on' => true, 'id' => '1_2'], 'instagram' => ['on' => true, 'id' => '3']]]);
    PostInsight::factory()->for($post)->create(['channel' => 'facebook', 'saves' => null]);
    PostInsight::factory()->for($post)->create(['channel' => 'instagram', 'saves' => 12]);

    $insights = $post->insights()->get()->keyBy('channel');

    expect($insights)->toHaveCount(2)
        ->and($insights['facebook']->saves)->toBeNull()
        ->and($insights['instagram']->saves)->toBe(12);

    expect(fn () => PostInsight::factory()->for($post)->create(['channel' => 'facebook']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('cancella gli insights insieme al post', function () {
    $user = User::factory()->create();
    $post = Post::factory()->create(['user_id' => $user->id, 'created_by_user_id' => $user->id,
        'channels' => ['facebook' => ['on' => true, 'id' => '1_2'], 'instagram' => ['on' => true, 'id' => '3']]]);
    PostInsight::factory()->for($post)->create();

    $post->forceDelete();

    expect(PostInsight::count())->toBe(0);
});

it('tiene un solo snapshot follower per account, canale e giorno', function () {
    $user = User::factory()->create();
    FollowerSnapshot::factory()->for($user)->create(['channel' => 'linkedin', 'date' => '2026-11-30']);
    FollowerSnapshot::factory()->for($user)->create(['channel' => 'linkedin', 'date' => '2026-12-01']);

    expect(fn () => FollowerSnapshot::factory()->for($user)->create(['channel' => 'linkedin', 'date' => '2026-11-30']))
        ->toThrow(UniqueConstraintViolationException::class);
});
