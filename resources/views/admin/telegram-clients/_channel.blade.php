{{-- Channel badge for an AI-assistant client: Telegram bot or site chat. Param: $client --}}
@if ($client->isSite())
    <span class="inline-flex items-center gap-1 rounded-full bg-accent-soft px-2 py-0.5 text-[11px] font-semibold text-accent-ink">💬 {{ __('admin.tg_clients.channels.site') }}</span>
@else
    <span class="inline-flex items-center gap-1 rounded-full bg-[#229ED9]/10 px-2 py-0.5 text-[11px] font-semibold text-[#1a7fb0]">✈ {{ __('admin.tg_clients.channels.telegram') }}</span>
@endif
