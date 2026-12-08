<?php

use App\Models\User;
use App\Jobs\SendTelegramNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

test('password can be updated', function () {
    Queue::fake();
    $user = User::factory()->create([
        'telegram_chat_id' => '123456789',
        'telegram_chat_verified_at' => now(),
    ]);

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->put('/password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    Queue::assertPushed(SendTelegramNotification::class, function ($job) {
        return $job->chatId === '123456789'
            && str_contains($job->message, 'kata sandi');
    });
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->put('/password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('updatePassword', 'current_password')
        ->assertRedirect('/profile');
});
