<?php

use App\Models\TelegramLinkToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('authenticated user can create a short-lived telegram link token stored only as a hash', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('profile.telegram-link.create'));
    $response->assertRedirect(route('profile.edit'));
    $response->assertSessionHas('telegram_link_token');

    $token = $response->getSession()->get('telegram_link_token');
    $this->assertSame(64, strlen($token));
    $this->assertDatabaseHas('telegram_link_tokens', [
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $token),
    ]);
    $this->assertDatabaseMissing('telegram_link_tokens', [
        'user_id' => $user->id,
        'token_hash' => $token,
    ]);
});

test('gateway can verify a private telegram chat once with the generated token', function () {
    config(['services.telegram_gateway.internal_token' => 'gateway-secret']);
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('profile.telegram-link.create'));
    $token = session('telegram_link_token');

    $response = $this->withHeader('X-Internal-Token', 'gateway-secret')
        ->postJson('/api/internal/telegram/confirm-link', [
            'token' => $token,
            'chat_id' => '123456789',
        ]);

    $response->assertOk()->assertJson(['linked' => true]);
    $this->assertSame('123456789', $user->refresh()->telegram_chat_id);
    $this->assertNotNull($user->telegram_chat_verified_at);

    $this->postJson('/api/internal/telegram/confirm-link', [
        'token' => $token,
        'chat_id' => '123456789',
    ])->assertUnprocessable();
});

test('telegram link confirmation requires the gateway internal token', function () {
    User::factory()->create();

    $this->postJson('/api/internal/telegram/confirm-link', [
        'token' => str_repeat('a', 64),
        'chat_id' => '123456789',
    ])->assertForbidden();
});

test('gateway cannot verify an expired token or a group chat', function () {
    config(['services.telegram_gateway.internal_token' => 'gateway-secret']);
    $user = User::factory()->create();
    $token = str_repeat('a', 64);
    TelegramLinkToken::create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->subMinute(),
    ]);

    $this->withHeader('X-Internal-Token', 'gateway-secret')
        ->postJson('/api/internal/telegram/confirm-link', [
            'token' => $token,
            'chat_id' => '123456789',
        ])->assertUnprocessable();

    $this->actingAs($user)->post(route('profile.telegram-link.create'));
    $freshToken = session('telegram_link_token');

    $this->withHeader('X-Internal-Token', 'gateway-secret')
        ->postJson('/api/internal/telegram/confirm-link', [
            'token' => $freshToken,
            'chat_id' => '-1001234567890',
        ])->assertUnprocessable();
});

test('telegram chat can be linked to only one user', function () {
    config(['services.telegram_gateway.internal_token' => 'gateway-secret']);
    User::factory()->create([
        'telegram_chat_id' => '123456789',
        'telegram_chat_verified_at' => now(),
    ]);
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('profile.telegram-link.create'));
    $token = session('telegram_link_token');

    $this->withHeader('X-Internal-Token', 'gateway-secret')
        ->postJson('/api/internal/telegram/confirm-link', [
            'token' => $token,
            'chat_id' => '123456789',
        ])->assertStatus(409);

    $this->assertNull($user->refresh()->telegram_chat_id);
});

test('verified ownership can replace an unverified legacy chat id', function () {
    config(['services.telegram_gateway.internal_token' => 'gateway-secret']);
    $legacyUser = User::factory()->create(['telegram_chat_id' => '123456789']);
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('profile.telegram-link.create'));
    $token = session('telegram_link_token');

    $this->withHeader('X-Internal-Token', 'gateway-secret')
        ->postJson('/api/internal/telegram/confirm-link', [
            'token' => $token,
            'chat_id' => '123456789',
        ])->assertOk()->assertJson(['linked' => true]);

    $this->assertNull($legacyUser->refresh()->telegram_chat_id);
    $this->assertSame('123456789', $user->refresh()->telegram_chat_id);
});
