<?php

test('registration screen is not available', function () {
    $response = $this->get('/register');

    $response->assertNotFound();
    $this->assertGuest();
});

test('registration submissions cannot create users', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();
    $this->assertDatabaseCount('users', 0);
    $this->assertGuest();
});
