{{--
    Floating button (bottom-right, every public page, md and up — below md the
    action bar (partials/action-bar) does the same job). Collapsed to the bot
    avatar; the label slides out on hover/focus.
    AI configured → opens the site chat (partials/site-chat, [data-chat-open]).
    Otherwise → "Ask in Telegram" link (hidden when TELEGRAM_BOT_USERNAME is empty).
--}}
@php
    $chatOn = \App\Support\AiAssistant::configured();
    $botUrl = \App\Support\Telegram::botUrl('site');
@endphp
@if ($chatOn)
    <button type="button" data-chat-open aria-controls="site-chat" aria-expanded="false"
        aria-label="{{ __('site.chat.open') }}"
        class="tg-float group fixed max-md:hidden bottom-[max(1.25rem,env(safe-area-inset-bottom))] right-4 z-40 flex h-14 items-center gap-0 rounded-full bg-navy pr-0 text-white shadow-[0_10px_30px_-8px_rgb(8_28_51/0.6)] ring-1 ring-white/10 transition-all duration-300 hover:gap-2.5 hover:pr-5 focus-visible:gap-2.5 focus-visible:pr-5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40 motion-reduce:transition-none sm:right-6">
        {{-- Same avatar as the Telegram bot + a chat-bubble badge. --}}
        <span class="relative shrink-0">
            <img src="{{ asset('images/logo/winson-bot-128.png') }}" alt="" width="56" height="56" class="h-14 w-14 rounded-full">
            <span class="absolute -bottom-0.5 -right-0.5 grid h-5 w-5 place-items-center rounded-full bg-accent text-navy-deep ring-2 ring-white" aria-hidden="true">
                <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H10l-4.2 3.6c-.5.4-1.3.1-1.3-.6V16A2.5 2.5 0 0 1 4 13.5z"/></svg>
            </span>
        </span>
        <span class="max-w-0 whitespace-nowrap text-sm font-semibold opacity-0 transition-all duration-300 group-hover:max-w-56 group-hover:opacity-100 group-focus-visible:max-w-56 group-focus-visible:opacity-100 motion-reduce:transition-none">
            {{ __('site.chat.float') }}
        </span>
    </button>
@elseif ($botUrl)
    <a href="{{ $botUrl }}" target="_blank" rel="noopener"
        aria-label="{{ __('site.tg_cta.float') }}"
        class="tg-float group fixed max-md:hidden bottom-[max(1.25rem,env(safe-area-inset-bottom))] right-4 z-40 flex h-14 items-center gap-0 rounded-full bg-navy pr-0 text-white shadow-[0_10px_30px_-8px_rgb(8_28_51/0.6)] ring-1 ring-white/10 transition-all duration-300 hover:gap-2.5 hover:pr-5 focus-visible:gap-2.5 focus-visible:pr-5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40 sm:right-6">
        {{-- Winson chatbot avatar (same image as the Telegram bot's profile photo) + a small Telegram badge. --}}
        <span class="relative shrink-0">
            <img src="{{ asset('images/logo/winson-bot-128.png') }}" alt="" width="56" height="56" class="h-14 w-14 rounded-full">
            <span class="absolute -bottom-0.5 -right-0.5 grid h-5 w-5 place-items-center rounded-full bg-[#229ED9] ring-2 ring-white" aria-hidden="true">
                @include('partials.icons.telegram', ['class' => 'h-3 w-3'])
            </span>
        </span>
        <span class="max-w-0 whitespace-nowrap text-sm font-semibold opacity-0 transition-all duration-300 group-hover:max-w-56 group-hover:opacity-100 group-focus-visible:max-w-56 group-focus-visible:opacity-100">
            {{ __('site.tg_cta.float') }}
        </span>
    </a>
@endif
