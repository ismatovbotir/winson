// Quote cart ("Savat" / "Корзина") — a list of models the visitor wants a price for.
// No prices, no checkout: it only fills the "Narx so'rash" modal (quote.js).
// Lives in localStorage (per browser); everything works, just unsaved, if storage is blocked.
const KEY = 'winson-quote-cart';
const MAX_ITEMS = 50;
const MAX_QTY = 9999;

const read = () => {
    try {
        const items = JSON.parse(localStorage.getItem(KEY) ?? '[]');
        return Array.isArray(items) ? items.filter((i) => i && Number.isInteger(i.id) && i.qty > 0) : [];
    } catch {
        return [];
    }
};

let items = read();

const clampQty = (n) => Math.min(MAX_QTY, Math.max(1, Number.parseInt(n, 10) || 1));

const save = () => {
    try {
        localStorage.setItem(KEY, JSON.stringify(items));
    } catch {
        // Private mode / storage blocked: keep the in-memory cart for this page.
    }
    render();
    document.dispatchEvent(new CustomEvent('quote-cart:change', { detail: { items: [...items] } }));
};

export const cart = {
    items: () => items.map((i) => ({ ...i })),
    count: () => items.length,
    has: (id) => items.some((i) => i.id === id),
    add(product) {
        if (!this.has(product.id) && items.length < MAX_ITEMS) {
            items.push({ id: product.id, name: product.name, url: product.url, image: product.image, qty: 1 });
            save();
        }
    },
    remove(id) {
        items = items.filter((i) => i.id !== id);
        save();
    },
    setQty(id, qty) {
        const item = items.find((i) => i.id === id);
        if (item) {
            item.qty = clampQty(qty);
            save();
        }
    },
    clear() {
        items = [];
        save();
    },
};

/** Product data from a [data-cart-id] element. */
export const productFrom = (el) => ({
    id: Number.parseInt(el.dataset.cartId, 10),
    name: el.dataset.cartName ?? '',
    url: el.dataset.cartUrl ?? '',
    image: el.dataset.cartImage ?? '',
});

function render() {
    const count = items.length;

    // "Add to cart" toggles.
    document.querySelectorAll('[data-cart-toggle]').forEach((button) => {
        const inCart = cart.has(Number.parseInt(button.dataset.cartId, 10));
        button.setAttribute('aria-pressed', inCart ? 'true' : 'false');
        button.querySelector('[data-cart-label-add]')?.toggleAttribute('hidden', inCart);
        button.querySelector('[data-cart-label-in]')?.toggleAttribute('hidden', !inCart);
    });

    // Count badges.
    document.querySelectorAll('[data-cart-count]').forEach((badge) => {
        badge.textContent = String(count);
        badge.hidden = count === 0;
    });

    document.querySelectorAll('[data-cart-empty-note]').forEach((note) => {
        note.hidden = count > 0;
    });

    // "Narx so'rash" buttons that need a non-empty cart: deactivated while empty.
    document.querySelectorAll('[data-quote-cart]').forEach((button) => {
        button.setAttribute('aria-disabled', count === 0 ? 'true' : 'false');
        button.title = count === 0 ? (button.dataset.emptyHint ?? '') : '';
    });
}

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-cart-toggle]');
    if (!toggle) {
        return;
    }
    event.preventDefault();
    event.stopPropagation();
    const product = productFrom(toggle);
    cart.has(product.id) ? cart.remove(product.id) : cart.add(product);
});

// Another tab changed the cart.
window.addEventListener('storage', (event) => {
    if (event.key === KEY) {
        items = read();
        render();
        document.dispatchEvent(new CustomEvent('quote-cart:change', { detail: { items: [...items] } }));
    }
});

render();
