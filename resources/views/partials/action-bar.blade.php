{{--
    Mobile quick-contact bar (below md, every public page): "Narx so'rash"
    (opens the quote dialog — cart or free-text model), the site chat (AI
    configured; otherwise the Telegram bot) and a phone call. Chat/Telegram/phone
    cells appear only when configured; the quote
    cell is always there. The layout <body> reserves the bar's height
    (pb-…, md:pb-0) so the footer isn't covered. Fixed flex ratios, so the
    uz ↔ ru switch doesn't reflow it.
--}}
@php
    $barChat = \App\Support\AiAssistant::configured();
    $barBot = \App\Support\Telegram::botUrl('bar');
    $barPhone = \App\Support\Contacts::all()['phone_url'];
@endphp
<nav aria-label="{{ __('site.actionbar.label') }}"
    class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 px-3 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-[0_-8px_24px_-12px_rgb(8_28_51/0.25)] backdrop-blur md:hidden">
    <div class="flex gap-2">
        <a href="#contact" data-quote
            class="relative flex min-h-12 flex-[2] items-center justify-center gap-2 rounded-md bg-accent px-3 font-semibold text-navy-deep shadow-sm transition active:brightness-95 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40">
            <span class="bg-barcode inline-block h-3.5 w-5" aria-hidden="true"></span>
            <span class="whitespace-nowrap">{{ __('site.actionbar.quote') }}</span>
            <span data-cart-count hidden class="grid h-5 min-w-5 place-items-center rounded-full bg-navy-deep px-1 font-mono text-[11px] font-bold text-accent">0</span>
        </a>
        @if ($barChat)
            <button type="button" data-chat-open aria-controls="site-chat" aria-expanded="false"
                class="flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-md border border-line px-1 py-1 text-[11px] font-semibold leading-tight text-navy transition active:bg-canvas-alt focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40">
                <img src="{{ asset('images/logo/winson-bot-128.png') }}" alt="" width="20" height="20" class="h-5 w-5 shrink-0 rounded-full">
                <span class="whitespace-nowrap">{{ __('site.actionbar.chat') }}</span>
            </button>
        @elseif ($barBot)
            <a href="{{ $barBot }}" target="_blank" rel="noopener"
                class="flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-md border border-line px-1 py-1 text-[11px] font-semibold leading-tight text-navy transition active:bg-canvas-alt focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40">
                <span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-[#229ED9] text-white">@include('partials.icons.telegram', ['class' => 'h-3 w-3'])</span>
                <span class="whitespace-nowrap">{{ __('site.actionbar.telegram') }}</span>
            </a>
        @endif
        @if ($barPhone)
            <a href="{{ $barPhone }}"
                class="flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-md border border-line px-1 py-1 text-[11px] font-semibold leading-tight text-navy transition active:bg-canvas-alt focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-accent/40">
                @include('partials.icons.phone', ['class' => 'h-5 w-5 shrink-0 text-accent-ink'])
                <span class="whitespace-nowrap">{{ __('site.actionbar.call') }}</span>
            </a>
        @endif
    </div>
</nav>
