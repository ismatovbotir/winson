<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AI-assistant clients of every channel (`channel`): telegram = bot users
     * (registration in TelegramWebhookController: language → own phone → name →
     * surname; registered_at marks the end), site = website chat visitors
     * (identified by an encrypted cookie holding `site_token`; no Telegram ids).
     */
    public function up(): void
    {
        Schema::create('telegram_clients', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 10)->default('telegram')->index(); // telegram | site
            $table->unsignedBigInteger('telegram_user_id')->nullable()->unique(); // null for site visitors
            $table->bigInteger('chat_id')->nullable();
            $table->string('site_token', 64)->nullable()->unique(); // site chat cookie
            $table->string('first_name')->nullable(); // Telegram profile
            $table->string('last_name')->nullable();
            $table->string('username')->nullable();
            $table->string('name', 60)->nullable(); // entered at registration
            $table->string('surname', 60)->nullable();
            $table->string('registration_step', 20)->nullable(); // name | surname while registering
            $table->string('language_code', 10)->nullable(); // Telegram app language
            $table->string('lang', 5)->nullable(); // chosen bot language: uz | ru
            $table->string('phone', 40)->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_clients');
    }
};
