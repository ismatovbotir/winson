<?php

namespace App\Console\Commands;

use App\Support\Telegram;
use Illuminate\Console\Command;

/**
 * One-time (and after domain changes) bot setup: webhook, menu button that
 * opens the Mini App, bot commands. Needs TELEGRAM_BOT_TOKEN and a public
 * HTTPS APP_URL (Telegram can't reach localhost).
 */
class TelegramSetup extends Command
{
    protected $signature = 'telegram:setup {--info : Only show the current webhook status}';

    protected $description = 'Register the Telegram webhook, Mini App menu button and bot commands';

    public function handle(): int
    {
        if (! Telegram::configured()) {
            $this->error('TELEGRAM_BOT_TOKEN is not set in .env.');

            return self::FAILURE;
        }

        if ($this->option('info')) {
            $this->line(json_encode(Telegram::api('getWebhookInfo'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if (! Telegram::webhookUrlIsHttps()) {
            $this->error('APP_URL must be public HTTPS for Telegram (now: '.Telegram::webhookUrl().').');

            return self::FAILURE;
        }

        // Same steps as the "Run full setup" button in admin → Settings → Telegram.
        $steps = Telegram::setup();

        $failed = false;
        foreach ($steps as $name => $result) {
            $ok = (bool) ($result['ok'] ?? false);
            $failed = $failed || ! $ok;
            $ok ? $this->info("✓ {$name}") : $this->error("✗ {$name}: ".($result['description'] ?? 'no response'));
        }

        $this->line('Mini App URL: '.route('tg.entry'));
        $this->line('Notification recipients: admin → Settings → Telegram (send /id to the bot to get a chat id).');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
