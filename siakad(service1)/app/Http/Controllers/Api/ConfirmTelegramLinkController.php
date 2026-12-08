<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TelegramLinkToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConfirmTelegramLinkController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:64', 'regex:/\A[a-zA-Z0-9]+\z/'],
            'chat_id' => ['required', 'string', 'regex:/\A[1-9][0-9]{0,19}\z/'],
        ]);

        return DB::transaction(function () use ($validated) {
            $linkToken = TelegramLinkToken::query()
                ->where('token_hash', hash('sha256', $validated['token']))
                ->lockForUpdate()
                ->first();

            if (
                ! $linkToken
                || $linkToken->consumed_at !== null
                || $linkToken->expires_at->isPast()
            ) {
                return response()->json(['linked' => false], 422);
            }

            $user = User::query()->lockForUpdate()->findOrFail($linkToken->user_id);
            $chatAlreadyLinked = User::query()
                ->where('telegram_chat_id', $validated['chat_id'])
                ->whereNotNull('telegram_chat_verified_at')
                ->where('id', '!=', $user->id)
                ->exists();

            if ($chatAlreadyLinked) {
                return response()->json(['linked' => false], 409);
            }

            User::query()
                ->where('telegram_chat_id', $validated['chat_id'])
                ->whereNull('telegram_chat_verified_at')
                ->where('id', '!=', $user->id)
                ->update(['telegram_chat_id' => null]);

            $user->forceFill([
                'telegram_chat_id' => $validated['chat_id'],
                'telegram_chat_verified_at' => now(),
            ])->save();

            $linkToken->update(['consumed_at' => now()]);

            return response()->json(['linked' => true]);
        });
    }
}
