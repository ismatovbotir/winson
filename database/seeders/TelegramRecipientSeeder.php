<?php

namespace Database\Seeders;

use App\Models\TelegramRecipient;
use Illuminate\Database\Seeder;

/**
 * The first notification recipient = TELEGRAM_ADMIN_CHAT_ID (role main, all
 * events). Only when the id is set and no recipients exist yet — never touches
 * recipients configured in the admin.
 */
class TelegramRecipientSeeder extends Seeder
{
    public function run(): void
    {
        $chatId = trim((string) config('services.telegram.admin_chat_id'));
        if ($chatId === '' || TelegramRecipient::query()->exists()) {
            return;
        }

        TelegramRecipient::create([
            'name' => 'Admin',
            'chat_id' => $chatId,
            'role' => 'main',
            'events' => TelegramRecipient::ROLE_EVENTS['main'],
            'is_active' => true,
        ]);
    }
}
