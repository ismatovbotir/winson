<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who gets the bot's admin notifications (App\Models\TelegramRecipient):
     * a person or a managers' group (chat ids of groups are negative), with the
     * events they subscribed to. Empty for an event → TELEGRAM_ADMIN_CHAT_ID.
     */
    public function up(): void
    {
        Schema::create('telegram_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('chat_id', 40);
            $table->string('role', 20)->default('other'); // main | orders | other
            $table->json('events')->nullable(); // TelegramRecipient::EVENTS
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_recipients');
    }
};
