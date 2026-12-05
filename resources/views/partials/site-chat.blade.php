{{--
    Site chat = the Telegram bot's AI assistant on the website (SiteChatController,
    resources/js/chat.js). Only rendered when the AI is configured. Opened by any
    [data-chat-open] element (desktop floating button, mobile action bar). History
    is fetched on the first open, never on page load, so page views create no rows.
    Desktop: fixed card bottom-right · mobile: full-height sheet. Messages are built
    with DOM APIs (textContent only); only links to our own origin are clickable.
--}}
@php $chatBot = \App\Support\Telegram::botUrl('chat'); @endphp
<section id="site-chat" data-site-chat hidden
    role="dialog" aria-modal="false" aria-labelledby="site-chat-title"
    data-history-url="{{ route('chat.history') }}"
    data-send-url="{{ route('chat.send') }}"
    data-contact-url="{{ route('chat.contact') }}"
    data-origin="{{ rtrim(config('app.url'), '/') }}"
    data-greeting="{{ __('site.chat.greeting') }}"
    data-msg-typing="{{ __('site.chat.typing') }}"
    data-msg-guide="{{ __('site.chat.guide') }}"
    data-msg-error="{{ __('site.chat.error') }}"
    data-msg-throttle="{{ __('site.chat.throttle') }}"
    data-msg-unavailable="{{ __('site.chat.unavailable') }}"
    data-msg-too-long="{{ __('site.chat.too_long') }}"
    data-msg-contact-title="{{ __('site.chat.contact_title') }}"
    data-msg-contact-body="{{ __('site.chat.contact_body') }}"
    data-msg-contact-name="{{ __('site.chat.contact_name') }}"
    data-msg-contact-phone="{{ __('site.chat.contact_phone') }}"
    data-msg-contact-submit="{{ __('site.chat.contact_submit') }}"
    data-msg-contact-sending="{{ __('site.chat.contact_sending') }}"
    data-msg-contact-later="{{ __('site.chat.contact_later') }}"
    data-msg-contact-ok="{{ __('site.chat.contact_ok') }}"
    data-msg-invalid-name="{{ __('site.quote.invalid_name') }}"
    data-msg-invalid-phone="{{ __('site.quote.invalid_phone') }}"
    class="site-chat fixed inset-0 z-50 flex h-dvh flex-col overflow-hidden bg-canvas md:inset-auto md:right-6 md:bottom-6 md:h-[min(640px,calc(100dvh-3rem))] md:w-[400px] md:rounded-2xl md:border md:border-line md:shadow-[0_24px_60px_-18px_rgb(8_28_51/0.55)]">

    {{-- Header --}}
    <header class="relative shrink-0 overflow-hidden bg-navy-deep px-4 pt-[max(0.75rem,env(safe-area-inset-top))] pb-3 text-white">
        <div class="relative flex items-center gap-3">
            <span class="relative shrink-0">
                <img src="{{ asset('images/logo/winson-bot-128.png') }}" alt="" width="44" height="44" class="h-11 w-11 rounded-full ring-2 ring-accent/40">
                <span class="absolute right-0 bottom-0 h-3 w-3 rounded-full bg-accent ring-2 ring-navy-deep" aria-hidden="true"></span>
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="site-chat-title" class="truncate text-base font-bold leading-tight">{{ __('site.chat.title') }}</h2>
                <p class="truncate font-mono text-[10.5px] uppercase tracking-[0.12em] text-accent">{{ __('site.chat.status') }}</p>
            </div>
            @if ($chatBot)
                <a href="{{ $chatBot }}" target="_blank" rel="noopener"
                    title="{{ __('site.chat.continue_tg') }}" aria-label="{{ __('site.chat.continue_tg') }}"
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-md text-canvas/80 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                    <span class="grid h-6 w-6 place-items-center rounded-full bg-[#229ED9] text-white">@include('partials.icons.telegram', ['class' => 'h-3.5 w-3.5'])</span>
                </a>
            @endif
            <button type="button" data-chat-close aria-label="{{ __('site.chat.close') }}"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-md text-canvas/80 transition hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
            </button>
        </div>
        @if ($chatBot)
            {{-- Visible label on mobile, where there's room for it. --}}
            <a href="{{ $chatBot }}" target="_blank" rel="noopener"
                class="relative mt-2 inline-flex min-h-11 items-center gap-2 rounded-md px-1 text-xs font-semibold text-accent hover:text-white md:hidden">
                {{ __('site.chat.continue_tg') }} <span aria-hidden="true">↗</span>
            </a>
        @endif
        {{-- Static cyan edge (no sweeping animations on this site). --}}
        <span class="absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-accent/70 to-transparent" aria-hidden="true"></span>
    </header>

    {{-- Messages --}}
    <div data-chat-scroll class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-4">
        <div data-chat-log role="log" aria-live="polite" aria-label="{{ __('site.chat.log_label') }}" class="flex flex-col gap-3"></div>

        <div data-chat-chips class="mt-3 flex flex-col items-start gap-2" role="group" aria-label="{{ __('site.chat.chips_label') }}">
            @foreach (__('site.chat.chips') as $chip)
                <button type="button" data-chat-chip
                    class="min-h-11 max-w-full rounded-2xl border border-accent/50 bg-white px-3.5 py-2 text-left text-sm font-medium text-accent-ink transition hover:border-accent hover:bg-accent-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">{{ $chip }}</button>
            @endforeach
        </div>

        <div data-chat-typing hidden class="mt-3 flex items-center gap-2 text-xs text-ink-soft" role="status">
            <span class="flex gap-1 rounded-2xl rounded-tl-sm border border-line bg-white px-3 py-3" aria-hidden="true">
                <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-accent-ink motion-reduce:animate-none"></span>
                <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-accent-ink [animation-delay:150ms] motion-reduce:animate-none"></span>
                <span class="h-1.5 w-1.5 animate-bounce rounded-full bg-accent-ink [animation-delay:300ms] motion-reduce:animate-none"></span>
            </span>
            <span>{{ __('site.chat.typing') }}</span>
        </div>
    </div>

    {{-- Composer --}}
    <form data-chat-form novalidate class="shrink-0 border-t border-line bg-white px-3 pt-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))]">
        <div class="flex items-end gap-2">
            <label for="site-chat-input" class="sr-only">{{ __('site.chat.input_label') }}</label>
            <textarea id="site-chat-input" data-chat-input rows="1" maxlength="1000"
                placeholder="{{ __('site.chat.placeholder') }}"
                class="max-h-32 min-h-11 flex-1 resize-none rounded-xl border border-line bg-canvas px-3 py-2.5 text-[15px] leading-snug text-ink placeholder:text-ink-soft/60 focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/30 focus:outline-none"></textarea>
            <button type="submit" data-chat-send aria-label="{{ __('site.chat.send') }}"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-accent text-navy-deep shadow-sm transition hover:brightness-105 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40 disabled:cursor-not-allowed disabled:opacity-50">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>
        <p class="mt-1.5 flex justify-between gap-2 font-mono text-[10.5px] text-ink-soft">
            <span class="max-md:hidden">{{ __('site.chat.hint') }}</span>
            <span>{{ __('site.chat.privacy') }}</span>
        </p>
    </form>
</section>
