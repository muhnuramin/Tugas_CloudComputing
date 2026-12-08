<?php

use App\Models\User;
use App\Jobs\SendTelegramNotification;
use Illuminate\Support\Facades\Queue;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('profile changes are sent only to a verified Telegram chat', function () {
    Queue::fake();
    $user = User::factory()->create([
        'telegram_chat_id' => '123456789',
        'telegram_chat_verified_at' => now(),
    ]);

    $this->actingAs($user)->patch('/profile', [
        'name' => 'Updated Name',
        'email' => $user->email,
    ])->assertRedirect('/profile');

    Queue::assertPushed(SendTelegramNotification::class, function ($job) {
        return $job->chatId === '123456789'
            && str_contains($job->message, 'Akun SIAKAD Diperbarui')
            && str_contains($job->message, 'nama');
    });
});

test('profile updates cannot set an unverified Telegram chat id', function () {
    Queue::fake();
    $user = User::factory()->create();

    $this->actingAs($user)->patch('/profile', [
        'name' => 'Updated Name',
        'email' => $user->email,
        'telegram_chat_id' => '987654321',
    ])->assertRedirect('/profile');

    $this->assertNull($user->refresh()->telegram_chat_id);
    Queue::assertNotPushed(SendTelegramNotification::class);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertNull($user->fresh());
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('userDeletion', 'password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});
