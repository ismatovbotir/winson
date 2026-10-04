// "Narx so'rash" modal — see resources/views/partials/quote-dialog.blade.php.
// Shows the quote cart (cart.js) as a table of model + qty and posts it with the contacts.
import { cart, productFrom } from './cart';

const dialog = document.querySelector('[data-quote-dialog]');

if (dialog && typeof dialog.showModal === 'function') {
    const form = dialog.querySelector('[data-quote-form]');
    const success = dialog.querySelector('[data-quote-success]');
    const alertBox = dialog.querySelector('[data-quote-alert]');
    const submit = dialog.querySelector('[data-quote-submit]');
    const itemsBox = dialog.querySelector('[data-quote-items]');
    const itemsBody = dialog.querySelector('[data-quote-items-body]');
    const itemsCount = dialog.querySelector('[data-quote-items-count]');
    const modelBox = dialog.querySelector('[data-quote-model-box]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let forceModel = false; // opened from the search page with a free-text model

    const showError = (field, message) => {
        const el = form.querySelector(`[data-error="${field}"]`);
        const input = form.elements[field];
        if (el) {
            el.textContent = message ?? '';
            el.classList.toggle('hidden', !message);
        }
        if (input) {
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
            input.classList.toggle('border-red-400', Boolean(message));
        }
    };

    const showAlert = (message) => {
        alertBox.textContent = message;
        alertBox.classList.remove('hidden');
    };

    const resetErrors = () => {
        form.querySelectorAll('[data-error]').forEach((el) => showError(el.dataset.error, null));
        alertBox.classList.add('hidden');
    };

    const setSending = (on) => {
        submit.disabled = on;
        dialog.querySelector('[data-quote-submit-label]').classList.toggle('hidden', on);
        dialog.querySelector('[data-quote-sending]').classList.toggle('hidden', !on);
    };

    // --- Items table (built with DOM APIs, never innerHTML from data) ---------------
    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    const stepButton = (label, aria, onClick) => {
        const b = el('button', 'grid h-8 w-8 place-items-center text-lg leading-none text-navy transition hover:bg-canvas-alt disabled:opacity-40', label);
        b.type = 'button';
        b.setAttribute('aria-label', aria);
        b.addEventListener('click', onClick);
        return b;
    };

    const row = (item, index) => {
        const tr = el('tr', 'border-t border-line');
        tr.dataset.id = String(item.id);

        tr.append(el('td', 'py-2.5 pr-2 align-middle font-mono text-xs text-ink-soft', String(index + 1)));

        const nameCell = el('td', 'py-2.5 pr-3 align-middle');
        const nameWrap = el('div', 'flex items-center gap-2.5');
        if (item.image) {
            const img = el('img', 'h-9 w-9 shrink-0 rounded-md bg-canvas-alt object-contain p-0.5');
            img.src = item.image;
            img.alt = '';
            img.loading = 'lazy';
            nameWrap.append(img);
        }
        const name = item.url && item.url.startsWith(location.origin) ? el('a', 'font-medium text-navy hover:text-accent-ink', item.name) : el('span', 'font-medium text-navy', item.name);
        if (name.tagName === 'A') name.href = item.url;
        nameWrap.append(name);
        nameCell.append(nameWrap);
        tr.append(nameCell);

        const qtyCell = el('td', 'py-2.5 align-middle');
        const stepper = el('div', 'inline-flex items-center overflow-hidden rounded-md border border-line bg-white');
        const input = el('input', 'h-8 w-12 border-x border-line bg-white text-center font-mono text-sm text-ink focus:outline-none [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none');
        input.type = 'number';
        input.min = '1';
        input.max = '9999';
        input.inputMode = 'numeric';
        input.value = String(item.qty);
        input.dataset.qty = '';
        input.setAttribute('aria-label', `${dialog.dataset.msgQty} — ${item.name}`);
        input.addEventListener('change', () => cart.setQty(item.id, input.value));
        const minus = stepButton('−', dialog.dataset.msgLess, () => cart.setQty(item.id, Number(input.value) - 1));
        const plus = stepButton('+', dialog.dataset.msgMore, () => cart.setQty(item.id, Number(input.value) + 1));
        minus.dataset.minus = '';
        stepper.append(minus, input, plus);
        qtyCell.append(stepper);
        tr.append(qtyCell);

        const removeCell = el('td', 'py-2.5 pl-2 text-right align-middle');
        const remove = stepButton('×', `${dialog.dataset.msgRemove} — ${item.name}`, () => cart.remove(item.id));
        remove.className = 'grid h-8 w-8 place-items-center rounded-md text-lg text-ink-soft transition hover:bg-red-50 hover:text-red-600';
        removeCell.append(remove);
        tr.append(removeCell);

        return tr;
    };

    let signature = '';
    const renderItems = () => {
        const items = cart.items();
        const next = items.map((i) => i.id).join(',');

        if (next !== signature) {
            signature = next;
            itemsBody.replaceChildren(...items.map(row));
        } else {
            // Same rows: just sync quantities (don't rebuild — keeps focus in the qty input).
            items.forEach((item) => {
                const input = itemsBody.querySelector(`tr[data-id="${item.id}"] [data-qty]`);
                if (input && Number(input.value) !== item.qty) input.value = String(item.qty);
            });
        }

        itemsBody.querySelectorAll('tr').forEach((tr) => {
            const qty = Number(tr.querySelector('[data-qty]').value);
            tr.querySelector('[data-minus]').disabled = qty <= 1;
        });

        itemsCount.textContent = String(items.length);
        itemsBox.hidden = items.length === 0;
        // Free-text model only when there's nothing in the cart (or the search page asked for it).
        modelBox.hidden = items.length > 0 && !forceModel;
    };

    document.addEventListener('quote-cart:change', renderItems);

    // --- Open / close -------------------------------------------------------------
    const open = (trigger) => {
        // Name/phone typed earlier stay as a draft.
        success.hidden = true;
        form.hidden = false;
        resetErrors();

        // Product page "ask price": put this product in the cart first.
        if (trigger.dataset.cartId) {
            cart.add(productFrom(trigger));
        }
        forceModel = trigger.dataset.quoteModel !== undefined;
        form.elements.model.value = trigger.dataset.quoteModel ?? '';
        form.elements.page.value = location.pathname + location.search;
        renderItems();

        dialog.showModal();
        (form.elements.name.value ? form.elements.phone : form.elements.name).focus();
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-quote]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        // Cart-only buttons (header, homepage) stay inactive while the cart is empty.
        if (trigger.hasAttribute('data-quote-cart') && cart.count() === 0) {
            return;
        }
        open(trigger);
    });

    dialog.querySelectorAll('[data-quote-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
    // Click on the backdrop closes it.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    // --- Submit ---------------------------------------------------------------------
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        resetErrors();

        // Quick client-side checks; the server validates again.
        let invalid = false;
        ['name', 'phone'].forEach((field) => {
            const input = form.elements[field];
            if (!input.value.trim() || !input.checkValidity()) {
                // Own uz/ru text — the browser's validationMessage is in the browser's language.
                showError(field, field === 'name' ? dialog.dataset.msgName : dialog.dataset.msgPhone);
                invalid = true;
            }
        });
        if (invalid) {
            form.querySelector('[aria-invalid="true"]')?.focus();
            return;
        }

        const payload = Object.fromEntries(new FormData(form));
        payload.items = cart.items().map(({ id, qty }) => ({ id, qty }));

        setSending(true);
        try {
            const response = await fetch(dialog.dataset.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(payload),
            });

            if (response.ok) {
                form.hidden = true;
                success.hidden = false;
                form.reset();
                cart.clear();
                success.querySelector('[data-quote-close]').focus();
                return;
            }

            if (response.status === 422) {
                const { errors = {} } = await response.json();
                Object.entries(errors).forEach(([field, messages]) => {
                    if (field.startsWith('items')) {
                        showAlert(dialog.dataset.msgItems); // e.g. a product was deleted meanwhile
                    } else {
                        showError(field, messages[0]);
                    }
                });
                form.querySelector('[aria-invalid="true"]')?.focus();
                return;
            }

            showAlert(response.status === 429 ? dialog.dataset.msgThrottle : dialog.dataset.msgError);
        } catch {
            showAlert(dialog.dataset.msgError);
        } finally {
            setSending(false);
        }
    });
}
