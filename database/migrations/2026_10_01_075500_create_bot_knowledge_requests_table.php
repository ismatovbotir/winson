<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Setting instructions clients asked the bot for that had no published guide.
     * The bot marks them ([[request: …]]); each request is attached to a DRAFT
     * guide (inactive bot_knowledge row) that admins fill with steps + barcodes
     * and publish, then "send to waiting clients" delivers it.
     * status: open → sent (guide delivered) | dismissed.
     */
    public function up(): void
    {
        Schema::create('bot_knowledge_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bot_knowledge_id')->nullable()->constrained('bot_knowledge')->nullOnDelete();
            $table->foreignId('telegram_client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('telegram_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 100)->nullable();   // as the client/AI named it
            $table->text('question');                    // the client's message
            $table->string('language', 10)->default('uz_latn'); // uz_latn | uz_cyrl | ru | en
            $table->string('status', 12)->default('open');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['bot_knowledge_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_knowledge_requests');
    }
};
