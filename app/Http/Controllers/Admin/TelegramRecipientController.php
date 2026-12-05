<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramRecipient;
use App\Support\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Who receives the bot's admin notifications, per event (Telegram::notify).
 * Edited inline on Settings → Telegram: each row is its own form, so errors
 * go to the "recipient" bag and `recipient_form` says which row they belong to.
 */
class TelegramRecipientController extends Controller
{
    public function store(Request $request)
    {
        return $this->save($request, new TelegramRecipient, 'new');
    }

    public function update(Request $request, TelegramRecipient $recipient)
    {
        return $this->save($request, $recipient, (string) $recipient->id);
    }

    public function destroy(TelegramRecipient $recipient)
    {
        $recipient->delete();

        return $this->back()->with('status', __('admin.common.deleted'));
    }

    /** Short uz/ru test message — shows Telegram's error (e.g. the person never pressed /start). */
    public function test(TelegramRecipient $recipient)
    {
        if (! Telegram::configured()) {
            return $this->back()->withErrors(['telegram' => __('admin.telegram.no_token')]);
        }

        $events = collect($recipient->events ?? []);
        $lines = fn (string $locale) => __('admin.tg_recipients.test_text', [
            'name' => $recipient->name,
            'events' => $events->isEmpty() ? '—' : $events->map(fn ($e) => __('admin.tg_recipients.events.'.$e, [], $locale))->implode(', '),
        ], $locale);

        $result = Telegram::api('sendMessage', [
            'chat_id' => $recipient->chat_id,
            'text' => $lines('uz')."\n\n".$lines('ru'),
        ], log: false);

        if (! ($result['ok'] ?? false)) {
            return $this->back()->withErrors(['telegram' => __('admin.tg_recipients.test_failed', [
                'name' => $recipient->name,
                'error' => $result['description'] ?? __('admin.telegram.no_response'),
            ])]);
        }

        return $this->back()->with('status', __('admin.tg_recipients.test_sent', ['name' => $recipient->name]));
    }

    private function save(Request $request, TelegramRecipient $recipient, string $formKey)
    {
        $request->merge(['chat_id' => preg_replace('/\s+/', '', (string) $request->input('chat_id'))]);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            // Numeric id (groups are negative, e.g. -100…) or a public @channel.
            'chat_id' => ['required', 'string', 'max:40', 'regex:/^(-?\d{1,20}|@[A-Za-z0-9_]{5,32})$/'],
            'role' => ['required', Rule::in(TelegramRecipient::ROLES)],
            'events' => ['nullable', 'array'],
            'events.*' => [Rule::in(TelegramRecipient::EVENTS)],
        ]);

        if ($validator->fails()) {
            return $this->back()->withErrors($validator, 'recipient')->withInput()->with('recipient_form', $formKey);
        }

        $data = $validator->validated();
        // Nothing ticked → the role's default events (main = all, orders = orders + bot leads).
        $events = array_values(array_intersect(TelegramRecipient::EVENTS, $data['events'] ?? []));
        $data['events'] = $events ?: TelegramRecipient::ROLE_EVENTS[$data['role']];
        $data['is_active'] = $request->boolean('is_active');

        $recipient->fill($data)->save();

        return $this->back()->with('status', __('admin.common.saved'));
    }

    private function back()
    {
        return redirect()->to(route('admin.settings.telegram').'#recipients');
    }
}
