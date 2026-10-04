{{--
    Product tile on the category page, with its key characteristics as badges.
    The whole tile is clickable via the title's stretched link (::after); the
    "add to cart" button sits above it (a <button> can't live inside an <a>).
--}}
@php
    $badgeCodes = ['code_dimension', 'sensor', 'connection', 'ip_rating', 'os'];
    $badges = $product->featureValues
        ->filter(fn ($v) => in_array($v->feature->code, $badgeCodes, true))
        ->groupBy('feature_id')
        ->map(fn ($rows) => $rows->first()->feature->format($rows))
        ->filter()
        ->take(3);
    $productUrl = route('catalog.item', [isset($category) ? $category : $product->category, $product]);
@endphp
<article class="group relative flex gap-4 overflow-hidden rounded-xl border border-line bg-white p-4 transition hover:-translate-y-0.5 hover:border-accent/50 hover:shadow-[0_18px_40px_-20px_rgb(18_58_102/0.45)]">
    <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-lg bg-canvas-alt p-1.5">
        <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="88" height="88" loading="lazy" class="max-h-full max-w-full object-contain">
    </div>
    <div class="flex min-w-0 flex-1 flex-col">
        <h2 class="font-semibold text-navy group-hover:text-accent-ink">
            <a href="{{ $productUrl }}" class="after:absolute after:inset-0 focus:outline-none focus-visible:after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-accent">{{ $product->name }}</a>
        </h2>
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
        <div class="mt-auto flex flex-wrap items-end justify-between gap-2 pt-2.5">
            @if ($badges->isNotEmpty())
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($badges as $badge)
                        <span class="rounded bg-canvas-alt px-2 py-0.5 font-mono text-[11px] text-navy">{{ $badge }}</span>
                    @endforeach
                </div>
            @else
                <span></span>
            @endif
            @include('partials.cart-button', ['product' => $product, 'url' => $productUrl, 'size' => 'sm'])
        </div>
    </div>
</article>
