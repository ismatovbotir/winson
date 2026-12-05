{{--
    "Narx so'rash" modal. [data-quote] elements open it: with data-cart-* (product
    page) the product is added to the quote cart first; with an empty cart the
    free-text model field is shown instead of the table; data-quote-model
    (search page) pre-fills it. The cart is shown as a table of
    model + qty (resources/js/quote.js + cart.js) and posted to quote.store.
--}}
<dialog id="quote-dialog" data-quote-dialog
    data-url="{{ route('quote.store') }}"
    data-msg-error="{{ __('site.quote.error') }}"
    data-msg-throttle="{{ __('site.quote.throttle') }}"
    data-msg-name="{{ __('site.quote.invalid_name') }}"
    data-msg-phone="{{ __('site.quote.invalid_phone') }}"
    data-msg-items="{{ __('site.quote.invalid_items') }}"
    data-msg-qty="{{ __('site.quote.qty') }}"
    data-msg-less="{{ __('site.quote.less') }}"
    data-msg-more="{{ __('site.quote.more') }}"
    data-msg-remove="{{ __('site.quote.remove') }}"
    aria-labelledby="quote-title"
    class="m-0 mt-auto max-h-[92dvh] w-full max-w-none overflow-visible bg-transparent p-0 backdrop:bg-navy-deep/60 backdrop:backdrop-blur-sm sm:m-auto sm:max-w-lg sm:px-4">

    <div class="relative max-h-[92dvh] overflow-y-auto rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl">
        <div class="relative overflow-hidden bg-navy px-6 pt-6 pb-5 text-white">
            <span class="bg-barcode absolute top-5 right-14 h-6 w-16 text-accent/40" aria-hidden="true"></span>
            <p class="font-mono text-[11px] uppercase tracking-[0.18em] text-accent">{{ __('site.quote.kicker') }}</p>
            <h2 id="quote-title" class="mt-1 text-xl font-bold">{{ __('site.quote.title') }}</h2>
            <p class="mt-1 text-sm text-canvas/75">{{ __('site.quote.subtitle') }}</p>
            <button type="button" data-quote-close aria-label="{{ __('site.quote.close') }}"
                class="absolute top-4 right-4 grid h-9 w-9 place-items-center rounded-md text-canvas/70 transition hover:bg-white/10 hover:text-white">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
            </button>
        </div>

        <form data-quote-form novalidate class="space-y-4 px-6 py-5">
            <input type="hidden" name="page" data-quote-page>
            {{-- Honeypot (hidden from people and screen readers). --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <div data-quote-items hidden>
                <p class="mb-1.5 flex items-center gap-2 text-sm font-medium text-navy">
                    {{ __('site.quote.items') }}
                    <span class="rounded-full bg-accent-soft px-2 py-0.5 font-mono text-[11px] text-accent-ink" data-quote-items-count>0</span>
                </p>
                <div class="max-h-56 overflow-y-auto rounded-lg border border-line px-3">
                    <table class="w-full text-sm">
                        <thead class="sr-only">
                            <tr><th>#</th><th>{{ __('site.quote.model') }}</th><th>{{ __('site.quote.qty') }}</th><th>{{ __('site.quote.remove') }}</th></tr>
                        </thead>
                        <tbody data-quote-items-body class="[&>tr:first-child]:border-t-0"></tbody>
                    </table>
                </div>
                <p class="mt-1.5 text-xs text-ink-soft">{{ __('site.quote.items_hint') }}</p>
            </div>

            <div data-quote-model-box>
                <label for="quote-model" class="mb-1 block text-sm font-medium text-navy">{{ __('site.quote.model') }}</label>
                <input id="quote-model" name="model" type="text" maxlength="120" data-quote-model
                    placeholder="{{ __('site.quote.model_placeholder') }}"
                    class="w-full rounded-lg border border-line bg-canvas px-3 py-2.5 text-ink placeholder:text-ink-soft/60 focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/30 focus:outline-none">
                <p class="mt-1 hidden text-xs text-red-600" data-error="model"></p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="quote-name" class="mb-1 block text-sm font-medium text-navy">{{ __('site.quote.name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input id="quote-name" name="name" type="text" required minlength="2" maxlength="80" autocomplete="name"
                        class="w-full rounded-lg border border-line bg-canvas px-3 py-2.5 text-ink focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/30 focus:outline-none">
                    <p class="mt-1 hidden text-xs text-red-600" data-error="name"></p>
                </div>
                <div>
                    <label for="quote-phone" class="mb-1 block text-sm font-medium text-navy">{{ __('site.quote.phone') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                    <input id="quote-phone" name="phone" type="tel" required maxlength="30" pattern="\+?[0-9 \(\)\-]{7,25}" autocomplete="tel" inputmode="tel"
                        placeholder="+998 90 123 45 67"
                        class="w-full rounded-lg border border-line bg-canvas px-3 py-2.5 font-mono text-ink placeholder:text-ink-soft/60 focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/30 focus:outline-none">
                    <p class="mt-1 hidden text-xs text-red-600" data-error="phone"></p>
                </div>
            </div>

            <div>
                <label for="quote-message" class="mb-1 block text-sm font-medium text-navy">{{ __('site.quote.message') }}</label>
                <textarea id="quote-message" name="message" rows="3" maxlength="1000"
                    placeholder="{{ __('site.quote.message_placeholder') }}"
                    class="w-full resize-y rounded-lg border border-line bg-canvas px-3 py-2.5 text-ink placeholder:text-ink-soft/60 focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/30 focus:outline-none"></textarea>
                <p class="mt-1 hidden text-xs text-red-600" data-error="message"></p>
            </div>

            <p class="hidden rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" data-quote-alert role="alert"></p>

            <button type="submit" data-quote-submit
                class="flex w-full items-center justify-center gap-2.5 rounded-md bg-accent px-6 py-3 font-semibold text-navy-deep shadow-sm transition hover:brightness-105 disabled:cursor-wait disabled:opacity-70">
                <span class="bg-barcode inline-block h-3.5 w-5" aria-hidden="true"></span>
                <span data-quote-submit-label>{{ __('site.quote.submit') }}</span>
                <span class="hidden" data-quote-sending>{{ __('site.quote.sending') }}</span>
            </button>
            <p class="text-center text-xs text-ink-soft">{{ __('site.quote.privacy') }}</p>

            {{-- For people who'd rather not leave a number: the bot / a call. --}}
            @php
                $quoteBot = \App\Support\Telegram::botUrl('quote');
                $quotePhone = \App\Support\Contacts::all()['phone_url'];
            @endphp
            @if ($quoteBot || $quotePhone)
                <div class="border-t border-line pt-4 text-center">
                    <p class="text-xs text-ink-soft">{{ __('site.quote.alt_channels') }}</p>
                    <div class="mt-2 flex justify-center gap-2">
                        @if ($quoteBot)
                            <a href="{{ $quoteBot }}" target="_blank" rel="noopener"
                                class="inline-flex min-h-11 items-center gap-2 rounded-md border border-line px-4 text-sm font-semibold text-navy transition hover:border-accent">
                                <span class="grid h-5 w-5 place-items-center rounded-full bg-[#229ED9] text-white">@include('partials.icons.telegram', ['class' => 'h-3 w-3'])</span>
                                Telegram
                            </a>
                        @endif
                        @if ($quotePhone)
                            <a href="{{ $quotePhone }}"
                                class="inline-flex min-h-11 items-center gap-2 rounded-md border border-line px-4 text-sm font-semibold text-navy transition hover:border-accent">
                                @include('partials.icons.phone', ['class' => 'h-4 w-4 text-accent-ink'])
                                {{ __('site.actionbar.call') }}
                            </a>
                        @endif
                    </div>
                </div>
            @endif
        </form>

        <div data-quote-success hidden class="px-6 py-10 text-center" role="status">
            <div class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-accent-soft text-accent-ink">
                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <h3 class="mt-4 text-lg font-bold text-navy">{{ __('site.quote.success_title') }}</h3>
            <p class="mx-auto mt-1 max-w-xs text-sm text-ink-soft">{{ __('site.quote.success_body') }}</p>
            <button type="button" data-quote-close
                class="mt-6 rounded-md border border-line px-5 py-2.5 text-sm font-semibold text-navy transition hover:border-accent">{{ __('site.quote.close') }}</button>
        </div>
    </div>
</dialog>
