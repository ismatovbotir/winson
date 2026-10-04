@extends('tg.layout', ['back' => route('tg.category', $category)])

@php
    $gallery = collect([$product->image_url])->merge($product->images->pluck('url'))->filter()->unique()->values();
    $specGroups = \App\Support\FeatureTable::for($product);
    // Only http(s) links are ever saved (validated in SettingController).
    $storeUrl = \App\Models\Setting::get('tg_store_url');
@endphp

@section('content')
    @include('tg._header', [
        'title' => $product->name,
        'switch' => ['uz' => route('tg.product', [$category, $product, 'locale' => 'uz']), 'ru' => route('tg.product', [$category, $product, 'locale' => 'ru'])],
    ])

    {{-- Swipeable gallery --}}
    <div class="flex snap-x snap-mandatory gap-2 overflow-x-auto px-3 pb-1 [scrollbar-width:none]">
        @foreach ($gallery as $url)
            <img src="{{ $url }}" alt="{{ $product->name }}" class="tg-card aspect-[4/3] w-[88%] shrink-0 snap-center rounded-2xl object-contain p-3 {{ $gallery->count() === 1 ? 'w-full' : '' }}">
        @endforeach
    </div>

    <section class="tg-card mx-3 mt-3 rounded-2xl p-4">
        <p class="font-mono text-[11px] uppercase tracking-[0.14em] tg-link">{{ $category->name }}</p>
        <p class="mt-2 text-[15px] leading-relaxed">{{ $product->description }}</p>
    </section>

    @if ($specGroups->isNotEmpty())
        <section class="tg-card mx-3 mt-3 overflow-hidden rounded-2xl">
            <h2 class="px-4 pt-4 text-sm font-semibold">{{ __('site.catalog_pages.item_specs_title') }}</h2>
            @foreach ($specGroups as $group => $rows)
                <p class="px-4 pt-3 font-mono text-[10px] uppercase tracking-[0.16em] tg-hint">{{ __('site.filters.groups.'.$group) }}</p>
                <dl class="divide-y tg-sep px-4">
                    @foreach ($rows as [$feature, $value])
                        <div class="grid grid-cols-2 gap-3 py-2 text-sm"><dt class="tg-hint">{{ $feature->name }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            @endforeach
            <div class="h-3"></div>
        </section>
    @endif

    {{-- Outside Telegram (plain browser): no MainButton, so a normal link. --}}
    @if ($storeUrl)
        <div class="no-tg mx-3 mt-4">
            <a href="{{ $storeUrl }}" target="_blank" rel="noopener" class="tg-btn block rounded-xl py-3 text-center font-semibold">{{ __('site.tg.go_to_store') }}</a>
        </div>
        <style>.in-telegram .no-tg { display: none; }</style>
    @endif
@endsection

@push('scripts')
<script>
    (() => {
        // Telegram's main button → the store link from admin → Settings → Telegram Web App.
        const tg = window.Telegram?.WebApp;
        const url = @js($storeUrl);
        if (!tg || !tg.initData || !url) return;

        tg.MainButton.setParams({ text: @js(__('site.tg.go_to_store')), is_visible: true, is_active: true });
        tg.MainButton.onClick(() => {
            tg.HapticFeedback?.impactOccurred('light');
            // t.me links stay inside Telegram (a Telegram shop/channel); websites open in the browser.
            /^https:\/\/t\.me\//i.test(url) ? tg.openTelegramLink(url) : tg.openLink(url);
        });
    })();
</script>
@endpush
