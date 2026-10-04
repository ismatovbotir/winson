<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Full message log per client (admin card). Rows with a conversation id
     * are the AI's context; type = text, command, contact, photo, voice,
     * video, document, sticker, location, button, guide, other.
     */
    public function up(): void
    {
        Schema::create('telegram_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('telegram_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 10); // user | assistant | bot
            $table->string('type', 20)->default('text')->index();
            $table->text('text');
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_messages');
    }
};