<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\TelegramLinkToken;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(private NotificationService $notificationService) {}

    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());
        $changedFields = [];

        if ($user->isDirty('name')) {
            $changedFields[] = 'nama';
        }
        if ($user->isDirty('email')) {
            $changedFields[] = 'email';
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($changedFields !== [] && $user->hasTelegramChatId()) {
            $this->notificationService->notifyAccountUpdated($user, $changedFields);
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function createTelegramLink(Request $request): RedirectResponse
    {
        $token = Str::random(64);

        TelegramLinkToken::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes(10),
                'consumed_at' => null,
            ],
        );

        return Redirect::route('profile.edit')->with('telegram_link_token', $token);
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
