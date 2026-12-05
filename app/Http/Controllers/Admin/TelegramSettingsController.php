<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramRecipient;
use App\Support\Telegram;
use Illuminate\Http\Request;

/**
 * Settings → Telegram: bot status (getMe), webhook (info / set / delete / full
 * setup — same as `php artisan telegram:setup`), the Mini App store link and
 * notification recipients (TelegramRecipientController). Token/secret stay in .env.
 */
class TelegramSettingsController extends Controller
{
    public function show()
    {
        $configured = Telegram::configured();

        return view('admin.settings.telegram', [
            'groups' => SettingController::values('telegram'),
            'me' => $configured ? Telegram::api('getMe') : null,
            'webhook' => $configured ? Telegram::api('getWebhookInfo') : null,
            'recipients' => TelegramRecipient::orderBy('id')->get(),
        ]);
    }

    /** Web App block (tg_store_url) — same validation/normalizing as the other tabs. */
    public function update(Request $request, SettingController $settings)
    {
        return $settings->save($request, 'telegram');
    }

    public function setWebhook()
    {
        if ($error = $this->cannotSetUp()) {
            return back()->withErrors(['telegram' => $error]);
        }

        return $this->result(['webhook' => Telegram::setWebhook()]);
    }

    public function deleteWebhook()
    {
        if (! Telegram::configured()) {
            return back()->withErrors(['telegram' => __('admin.telegram.no_token')]);
        }

        return $this->result(['deleteWebhook' => Telegram::deleteWebhook()]);
    }

    public function setup()
    {
        if ($error = $this->cannotSetUp()) {
            return back()->withErrors(['telegram' => $error]);
        }

        return $this->result(Telegram::setup());
    }

    private function cannotSetUp(): ?string
    {
        if (! Telegram::configured()) {
            return __('admin.telegram.no_token');
        }

        return Telegram::webhookUrlIsHttps() ? null : __('admin.telegram.not_https', ['url' => Telegram::webhookUrl()]);
    }

    /** Flash every step's outcome ("✓ webhook", "✗ commands (ru): <Telegram's error>"). */
    private function result(array $steps)
    {
        $failed = [];
        $done = [];
        foreach ($steps as $name => $response) {
            if ($response['ok'] ?? false) {
                $done[] = '✓ '.$name;
            } else {
                $failed[] = '✗ '.$name.': '.($response['description'] ?? __('admin.telegram.no_response'));
            }
        }

        $redirect = redirect()->route('admin.settings.telegram');
        if ($done) {
            $redirect->with('status', __('admin.telegram.done').' '.implode(' · ', $done));
        }

        return $failed ? $redirect->withErrors(['telegram' => $failed]) : $redirect;
    }
}
