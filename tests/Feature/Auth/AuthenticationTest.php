<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('archive.parishes.index', absolute: false));

    $this->get(route('archive.parishes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('archive/Parishes'));
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('two-factor.login'));
    $response->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->from(route('login'))->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();

    $this->get(route('archive.parishes.index'))->assertRedirect(route('login'));
});

test('unknown accounts cannot authenticate', function () {
    $response = $this->from(route('login'))->post(route('login.store'), [
        'email' => 'unknown@example.com',
        'password' => 'password',
    ]);

    $response->assertRedirect(route('login'));
    $response->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();

    $this->get(route('archive.parishes.index'))->assertRedirect(route('login'));
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect(route('home'));

    $this->assertGuest();

    $this->get(route('archive.parishes.index'))->assertRedirect(route('login'));
});

test('users are rate limited', function () {
    $user = User::factory()->create();

    RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertTooManyRequests();
});

test('authenticated users opening login are redirected to the parish directory', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('login'));

    $response->assertRedirect(route('archive.parishes.index'));
});

test('login preserves the intended archive destination and query', function () {
    $user = User::factory()->create();
    $destination = route('archive.parishes.index', ['page' => 2, 'search' => 'Нясвіж']);
    $this->get($destination)->assertRedirect(route('login'));

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect($destination);
});

test('password recovery pages are unavailable', function (string $url) {
    $this->get($url)->assertNotFound();
})->with(['/forgot-password', '/reset-password/token']);

test('password recovery submissions are unavailable', function (string $url) {
    Notification::fake();
    $user = User::factory()->create();

    $this->post($url, [
        'email' => $user->email,
        'token' => 'unused-token',
        'password' => 'changed-password',
        'password_confirmation' => 'changed-password',
    ])->assertNotFound();

    Notification::assertNothingSent();
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'password' => $user->password,
    ]);
})->with(['/forgot-password', '/reset-password']);
