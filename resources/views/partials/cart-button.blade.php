{{--
    Quote-cart toggle (resources/js/cart.js). Params: $product, $url (its page),
    $size = 'sm' (product card) | 'lg' (item page). Sits above the card's stretched link.
--}}
@php $size ??= 'sm'; @endphp
<button type="button" data-cart-toggle aria-pressed="false"
    data-cart-id="{{ $product->id }}"
    data-cart-name="{{ $product->name }}"
    data-cart-url="{{ $url }}"
    data-cart-image="{{ $product->image_url }}"
    @class([
        'relative z-10 inline-flex shrink-0 items-center justify-center gap-1.5 rounded-md border font-semibold transition',
        'border-line bg-white text-navy hover:border-accent hover:bg-accent-soft',
        'aria-pressed:border-accent aria-pressed:bg-accent-soft aria-pressed:text-accent-ink',
        'px-2.5 py-1.5 text-xs' => $size === 'sm',
        'px-4 py-3 text-sm' => $size === 'lg',
    ])>
    <span data-cart-label-add class="inline-flex items-center gap-1.5">
        <svg class="{{ $size === 'lg' ? 'h-5 w-5' : 'h-4 w-4' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 4h2l2.2 10.2a1.5 1.5 0 0 0 1.5 1.2h8.6a1.5 1.5 0 0 0 1.5-1.1L20.5 8H6.2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9.5" cy="19.5" r="1.3"/><circle cx="17" cy="19.5" r="1.3"/><path d="M13 9.5v4M11 11.5h4" stroke-linecap="round"/></svg>
        {{ __('site.cart.add') }}
    </span>
    <span data-cart-label-in hidden class="inline-flex items-center gap-1.5">
        <svg class="{{ $size === 'lg' ? 'h-5 w-5' : 'h-4 w-4' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        {{ __('site.cart.in') }}
    </span>
</button>
