<?php

use App\Models\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/** Proprietà Google Analytics 4 per le statistiche degli articoli WordPress. */
function ga4Accounts(): array
{
    $admin = User::factory()->create(['parent_id' => null]);
    $child = User::factory()->create(['parent_id' => $admin->id]);
    Settings::factory()->create(['user_id' => $child->id]);

    return [$admin, $child];
}

function saveGa4(User $admin, User $child, ?string $propertyId)
{
    return test()->actingAs($admin)->put(route('account.update', $child), [
        'name' => $child->name,
        'email' => $child->email,
        'wordpress' => ['url' => 'https://example.it', 'username' => 'admin', 'ga4PropertyId' => $propertyId],
    ]);
}

it('saves the GA4 property id, normalized to digits', function (string $input) {
    [$admin, $child] = ga4Accounts();

    saveGa4($admin, $child, $input)->assertRedirect()->assertSessionHasNoErrors();

    expect($child->settings()->first()->ga4_property_id)->toBe('386884164');
})->with(['386884164', ' 386884164 ', 'properties/386884164']);

it('clears the GA4 property when emptied', function () {
    [$admin, $child] = ga4Accounts();
    $child->settings()->update(['ga4_property_id' => '386884164']);

    saveGa4($admin, $child, '')->assertRedirect();

    expect($child->settings()->first()->ga4_property_id)->toBeNull();
});

it('rejects a GA4 measurement id instead of the property id', function () {
    [$admin, $child] = ga4Accounts();

    saveGa4($admin, $child, 'G-ABC123XYZ')->assertSessionHasErrors('wordpress.ga4PropertyId');

    expect($child->settings()->first()->ga4_property_id)->toBeNull();
});

it('shows the property id and the service account email in the account form', function () {
    config(['services.ga4.service_account_email' => 'faper3@faper3.iam.gserviceaccount.com']);
    [$admin, $child] = ga4Accounts();
    $child->settings()->update(['ga4_property_id' => '386884164']);

    $this->actingAs($admin)->get(route('account.edit', $child))
        ->assertInertia(fn (Assert $page) => $page
            ->where('account.wordpress.ga4PropertyId', '386884164')
            ->where('account.wordpress.ga4ServiceAccount', 'faper3@faper3.iam.gserviceaccount.com'));
});
