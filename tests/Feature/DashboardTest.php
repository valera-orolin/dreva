<?php

use App\Models\User;

test('guests opening the home page are redirected to login', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});

test('verified users opening the home page are redirected to the parish directory', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/');

    $response->assertRedirect(route('archive.parishes.index'));
});

test('unverified users opening the home page are redirected to email verification', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get('/');

    $response->assertRedirect(route('verification.notice'));
});

test('the removed dashboard returns 404 for authenticated users', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertNotFound();
});
