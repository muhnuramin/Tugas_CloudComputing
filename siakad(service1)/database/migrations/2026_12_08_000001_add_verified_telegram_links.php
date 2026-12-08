<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('telegram_chat_verified_at')->nullable()->after('telegram_chat_id');
        });

        DB::table('users')
            ->where('telegram_chat_id', '')
            ->update(['telegram_chat_id' => null]);

        $duplicateChatIds = DB::table('users')
            ->select('telegram_chat_id')
            ->whereNotNull('telegram_chat_id')
            ->groupBy('telegram_chat_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('telegram_chat_id');

        foreach ($duplicateChatIds->chunk(500) as $chatIds) {
            DB::table('users')
                ->whereIn('telegram_chat_id', $chatIds)
                ->update(['telegram_chat_id' => null]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('telegram_chat_id');
        });

        Schema::create('telegram_link_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_link_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['telegram_chat_id']);
            $table->dropColumn('telegram_chat_verified_at');
        });
    }
};
