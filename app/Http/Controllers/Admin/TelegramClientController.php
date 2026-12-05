<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TelegramClient;
use App\Models\TelegramMessage;
use Illuminate\Http\Request;

class TelegramClientController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        // Bot and site-chat clients live in one table, typed by channel.
        $channel = in_array($request->query('channel'), TelegramClient::CHANNELS, true) ? $request->query('channel') : null;

        return view('admin.telegram-clients.index', [
            'clients' => TelegramClient::withCount(['messages', 'leads'])
                ->when($channel, fn ($query) => $query->where('channel', $channel))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")->orWhere('surname', 'like', "%{$q}%")
                    ->orWhere('username', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")))
                ->orderByDesc('last_seen_at')->paginate(30)->withQueryString(),
            'q' => $q,
            'channel' => $channel,
            'channelCounts' => TelegramClient::selectRaw('channel, COUNT(*) as n')->groupBy('channel')->pluck('n', 'channel'),
        ]);
    }

    /** Client card. Tabs: conversations (AI sessions) | log (every message, filterable by type). */
    public function show(Request $request, TelegramClient $client)
    {
        $tab = $request->query('tab') === 'log' ? 'log' : 'conversations';
        $type = in_array($request->query('type'), TelegramMessage::TYPES, true) ? $request->query('type') : null;

        $client->load(['conversations.messages', 'conversations.lead', 'leads.product']);

        return view('admin.telegram-clients.show', [
            'client' => $client,
            'tab' => $tab,
            'type' => $type,
            'log' => $tab === 'log'
                ? $client->messages()->reorder()->when($type, fn ($q) => $q->where('type', $type))->latest('id')->paginate(100)->withQueryString()
                : null,
            'typeCounts' => $client->messages()->reorder()->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type'),
        ]);
    }

    /** Block / unblock: a blocked client gets no answers from the bot / site chat. */
    public function update(Request $request, TelegramClient $client)
    {
        $client->update(['is_blocked' => $request->boolean('is_blocked')]);

        return back()->with('status', __('admin.common.saved'));
    }
}
