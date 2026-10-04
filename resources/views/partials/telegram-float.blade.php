{{--
    Floating "Ask in Telegram" button (bottom-right, every public page).
    Collapsed to an icon; the label slides out on hover/focus (desktop).
    Hidden when TELEGRAM_BOT_USERNAME is empty.
--}}
@php $botUrl = \App\Support\Telegram::botUrl('site'); @endphp
@if ($botUrl)
    <a href="{{ $botUrl }}" target="_blank" rel="noopener"
        aria-label="{{ __('site.tg_cta.float') }}"
        class="tg-float group fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] right-4 z-40 flex h-14 items-center gap-0 overflow-hidden rounded-full bg-[#229ED9] pl-4 pr-4 text-white shadow-[0_10px_30px_-8px_rgb(34_158_217/0.7)] transition-all duration-300 hover:gap-2.5 hover:pr-5 focus-visible:gap-2.5 focus-visible:pr-5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#229ED9]/40 sm:right-6">
        @include('partials.icons.telegram', ['class' => 'h-6 w-6 shrink-0 -translate-x-px'])
        <span class="max-w-0 whitespace-nowrap text-sm font-semibold opacity-0 transition-all duration-300 group-hover:max-w-56 group-hover:opacity-100 group-focus-visible:max-w-56 group-focus-visible:opacity-100">
            {{ __('site.tg_cta.float') }}
        </span>
    </a>
@endif
