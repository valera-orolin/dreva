<?php

use App\Models\User;

test('guests opening home are redirected to login', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});

test('verified users opening home are redirected to the parish directory', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('archive.parishes.index'));
});

test('unverified users opening home must verify their email', function () {
    $user = User::factory()->unverified()->create();

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('verification.notice'));
});
