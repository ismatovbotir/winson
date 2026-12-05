// Site chat widget — see resources/views/partials/site-chat.blade.php and SiteChatController.
// The bot's AI assistant on the website. Everything is built with DOM APIs and
// textContent (never innerHTML from data); only http(s) links to our own origin
// become clickable. History loads on the first open, not on page load.

const panel = document.querySelector('[data-site-chat]');

if (panel) {
    const d = panel.dataset;
    const log = panel.querySelector('[data-chat-log]');
    const scroller = panel.querySelector('[data-chat-scroll]');
    const chips = panel.querySelector('[data-chat-chips]');
    const typing = panel.querySelector('[data-chat-typing]');
    const form = panel.querySelector('[data-chat-form]');
    const input = panel.querySelector('[data-chat-input]');
    const sendButton = panel.querySelector('[data-chat-send]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const mobile = window.matchMedia('(max-width: 767.98px)');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    let opener = null;
    let loaded = false;
    let sending = false;
    let contactCard = null;

    const headers = (json = false) => ({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest', // not a page view (TrackPageView skips ajax)
        'X-CSRF-TOKEN': csrf,
        ...(json ? { 'Content-Type': 'application/json' } : {}),
    });

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    };

    // --- Links: only our own origin is clickable ---------------------------------
    const allowedOrigins = new Set([location.origin]);
    try {
        if (d.origin) allowedOrigins.add(new URL(d.origin).origin);
    } catch {
        /* ignore */
    }

    const appendText = (parent, text) => {
        const re = /https?:\/\/[^\s<>"'«»]+/g;
        let last = 0;
        for (const match of text.matchAll(re)) {
            let raw = match[0];
            const trailing = raw.match(/[.,;:!?)\]]+$/);
            if (trailing) raw = raw.slice(0, -trailing[0].length);
            parent.append(document.createTextNode(text.slice(last, match.index)));
            let url = null;
            try {
                url = new URL(raw);
            } catch {
                url = null;
            }
            if (url && ['http:', 'https:'].includes(url.protocol) && allowedOrigins.has(url.origin)) {
                const a = el('a', 'break-all font-medium text-accent-ink underline decoration-accent/50 underline-offset-2 hover:text-navy', url.pathname === '/' ? url.host : decodeURI(url.pathname));
                a.href = url.href;
                parent.append(a);
            } else {
                parent.append(document.createTextNode(raw));
            }
            last = match.index + raw.length;
        }
        parent.append(document.createTextNode(text.slice(last)));
    };

    // --- Rendering -----------------------------------------------------------------
    const scrollDown = () => {
        scroller.scrollTo({ top: scroller.scrollHeight, behavior: reduceMotion.matches ? 'auto' : 'smooth' });
    };

    const bubble = (role, text) => {
        const row = el('div', role === 'user' ? 'flex justify-end' : 'flex justify-start');
        const b = el(
            'div',
            role === 'user'
                ? 'max-w-[85%] whitespace-pre-line break-words rounded-2xl rounded-tr-sm bg-navy px-3.5 py-2.5 text-[15px] leading-snug text-white'
                : 'max-w-[88%] whitespace-pre-line break-words rounded-2xl rounded-tl-sm border border-line bg-white px-3.5 py-2.5 text-[15px] leading-snug text-ink shadow-[0_1px_0_rgb(16_30_54/0.04)]',
        );
        if (role === 'user') b.textContent = text;
        else appendText(b, text);
        row.append(b);
        log.append(row);
        return row;
    };

    const notice = (text) => {
        const p = el('p', 'rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700', text);
        p.setAttribute('role', 'alert');
        log.append(p);
        scrollDown();
    };

    const guideCard = (guide) => {
        const card = el('article', 'w-full max-w-[92%] overflow-hidden rounded-xl border border-line border-l-4 border-l-accent bg-white');
        const head = el('div', 'border-b border-line bg-canvas-alt/60 px-3.5 py-2');
        head.append(el('p', 'font-mono text-[10.5px] uppercase tracking-[0.14em] text-accent-ink', d.msgGuide));
        head.append(el('h3', 'mt-0.5 text-sm font-bold text-navy', guide.title));
        card.append(head);
        if (guide.text) {
            const body = el('div', 'whitespace-pre-line break-words px-3.5 py-2.5 text-sm leading-relaxed text-ink');
            appendText(body, guide.text);
            card.append(body);
        }
        (guide.images ?? []).forEach((image) => {
            const fig = el('figure', 'border-t border-line px-3.5 py-3');
            const img = el('img', 'mx-auto max-h-56 w-auto max-w-full bg-white object-contain');
            img.src = image.url;
            img.alt = image.caption ?? '';
            img.loading = 'lazy';
            fig.append(img);
            if (image.caption) fig.append(el('figcaption', 'mt-1.5 text-center text-xs text-ink-soft', image.caption));
            card.append(fig);
        });
        const row = el('div', 'flex justify-start');
        row.append(card);
        log.append(row);
    };

    const assistant = (text, guides = []) => {
        if (text) bubble('assistant', text);
        guides.forEach(guideCard);
    };

    // --- Inline contact form (buying intent without a phone) -----------------------
    const field = (name, label, attrs) => {
        const wrap = el('div');
        const id = `site-chat-${name}`;
        const lab = el('label', 'mb-1 block text-xs font-medium text-navy', label);
        lab.htmlFor = id;
        const inp = el('input', 'min-h-11 w-full rounded-lg border border-line bg-canvas px-3 py-2 text-[15px] text-ink focus:border-accent focus:bg-white focus:ring-2 focus:ring-accent/30 focus:outline-none');
        inp.id = id;
        inp.name = name;
        Object.entries(attrs).forEach(([k, v]) => inp.setAttribute(k, v));
        const err = el('p', 'mt-1 hidden text-xs text-red-600');
        err.dataset.error = name;
        wrap.append(lab, inp, err);
        return wrap;
    };

    const showContactForm = () => {
        if (contactCard?.isConnected) {
            scrollDown();
            return;
        }
        const card = el('form', 'w-full rounded-xl border border-accent/60 bg-accent-soft/60 p-3.5');
        card.noValidate = true;
        card.append(el('p', 'text-sm font-bold text-navy', d.msgContactTitle));
        card.append(el('p', 'mt-0.5 text-xs text-ink-soft', d.msgContactBody));

        const fields = el('div', 'mt-3 grid gap-2.5');
        fields.append(
            field('name', d.msgContactName, { type: 'text', required: '', minlength: '2', maxlength: '80', autocomplete: 'name' }),
            field('phone', d.msgContactPhone, { type: 'tel', required: '', maxlength: '30', pattern: '\\+?[0-9 \\(\\)\\-]{7,25}', autocomplete: 'tel', inputmode: 'tel', placeholder: '+998 90 123 45 67' }),
        );
        // Honeypot (hidden from people and screen readers).
        const trap = el('div', 'absolute -left-[9999px]');
        trap.setAttribute('aria-hidden', 'true');
        const trapInput = el('input');
        trapInput.name = 'website';
        trapInput.tabIndex = -1;
        trapInput.autocomplete = 'off';
        trap.append(trapInput);
        fields.append(trap);
        card.append(fields);

        const actions = el('div', 'mt-3 flex items-center gap-2');
        const submit = el('button', 'min-h-11 flex-1 rounded-md bg-accent px-4 text-sm font-semibold text-navy-deep transition hover:brightness-105 disabled:cursor-wait disabled:opacity-70', d.msgContactSubmit);
        submit.type = 'submit';
        const later = el('button', 'min-h-11 rounded-md px-4 text-sm font-medium text-ink-soft transition hover:bg-white hover:text-navy', d.msgContactLater);
        later.type = 'button';
        later.addEventListener('click', () => {
            card.remove();
            input.focus();
        });
        actions.append(submit, later);
        card.append(actions);

        const setError = (name, message) => {
            const inp = card.elements[name];
            const err = card.querySelector(`[data-error="${name}"]`);
            err.textContent = message ?? '';
            err.classList.toggle('hidden', !message);
            inp.setAttribute('aria-invalid', message ? 'true' : 'false');
            inp.classList.toggle('border-red-400', Boolean(message));
        };

        card.addEventListener('submit', async (event) => {
            event.preventDefault();
            let invalid = false;
            ['name', 'phone'].forEach((name) => {
                const inp = card.elements[name];
                const bad = !inp.value.trim() || !inp.checkValidity();
                // Own uz/ru text — the browser's validationMessage is in the browser's language.
                setError(name, bad ? (name === 'name' ? d.msgInvalidName : d.msgInvalidPhone) : null);
                invalid ||= bad;
            });
            if (invalid) {
                card.querySelector('[aria-invalid="true"]')?.focus();
                return;
            }

            submit.disabled = true;
            submit.textContent = d.msgContactSending;
            try {
                const response = await fetch(d.contactUrl, {
                    method: 'POST',
                    headers: headers(true),
                    body: JSON.stringify({
                        name: card.elements.name.value,
                        phone: card.elements.phone.value,
                        website: trapInput.value,
                        page: location.pathname + location.search,
                    }),
                });
                const data = await response.json().catch(() => ({}));
                if (response.ok) {
                    card.remove();
                    assistant(data.message || d.msgContactOk);
                    scrollDown();
                    input.focus();
                    return;
                }
                if (response.status === 422 && data.errors) {
                    Object.entries(data.errors).forEach(([name, messages]) => card.elements[name] && setError(name, messages[0]));
                    card.querySelector('[aria-invalid="true"]')?.focus();
                    return;
                }
                notice(response.status === 429 ? d.msgThrottle : data.message || d.msgError);
            } catch {
                notice(d.msgError);
            } finally {
                if (card.isConnected) {
                    submit.disabled = false;
                    submit.textContent = d.msgContactSubmit;
                }
            }
        });

        contactCard = card;
        log.append(card);
        scrollDown();
        card.elements.name.focus({ preventScroll: true });
    };

    // --- History (first open) ------------------------------------------------------
    const loadHistory = async () => {
        loaded = true;
        bubble('assistant', d.greeting);
        try {
            const response = await fetch(d.historyUrl, { headers: headers(), credentials: 'same-origin' });
            if (!response.ok) return;
            const data = await response.json();
            (data.messages ?? []).forEach((m) => (m.role === 'user' ? bubble('user', m.text) : assistant(m.text, m.guides ?? [])));
            if ((data.messages ?? []).length) chips.hidden = true;
            if (data.needs_contact) showContactForm();
            scroller.scrollTop = scroller.scrollHeight;
        } catch {
            /* greeting stays; sending will report errors */
        }
    };

    // --- Sending -------------------------------------------------------------------
    const autosize = () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 128)}px`;
    };

    const setSending = (on) => {
        sending = on;
        sendButton.disabled = on;
        typing.hidden = !on;
        if (on) scrollDown();
    };

    const send = async (text) => {
        text = text.trim();
        if (!text || sending) return;
        if (text.length > 1000) {
            notice(d.msgTooLong);
            return;
        }

        chips.hidden = true;
        bubble('user', text);
        input.value = '';
        autosize();
        setSending(true);

        try {
            const response = await fetch(d.sendUrl, {
                method: 'POST',
                headers: headers(true),
                credentials: 'same-origin',
                body: JSON.stringify({ message: text, page: location.pathname + location.search }),
            });
            const data = await response.json().catch(() => ({}));

            if (response.ok) {
                setSending(false);
                assistant(data.reply, data.guides ?? []);
                if (data.needs_contact) showContactForm();
                scrollDown();
                return;
            }

            setSending(false);
            if (response.status === 429) notice(data.error === 'limit' ? data.message : d.msgThrottle);
            else if (response.status === 403 || response.status === 404) notice(data.message || d.msgUnavailable);
            else if (response.status === 422) notice(d.msgTooLong);
            else notice(d.msgError);
            if (response.status !== 429 || data.error !== 'limit') {
                // Let them retry without retyping.
                input.value = text;
                autosize();
            }
        } catch {
            setSending(false);
            notice(d.msgError);
            input.value = text;
            autosize();
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        send(input.value);
    });

    input.addEventListener('keydown', (event) => {
        // Enter sends, Shift+Enter = new line (not while composing with an IME).
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            send(input.value);
        }
    });
    input.addEventListener('input', autosize);

    chips.querySelectorAll('[data-chat-chip]').forEach((chip) => chip.addEventListener('click', () => send(chip.textContent)));

    // --- Open / close --------------------------------------------------------------
    const lockScroll = (on) => document.documentElement.classList.toggle('overflow-hidden', on && mobile.matches);

    // The desktop floating launcher sits under the panel: hide it while the chat is open.
    const floatLauncher = document.querySelector('.tg-float[data-chat-open]');

    const open = (trigger) => {
        opener = trigger ?? document.activeElement;
        panel.hidden = false;
        if (floatLauncher) floatLauncher.hidden = true;
        lockScroll(true);
        document.querySelectorAll('[data-chat-open]').forEach((b) => b.setAttribute('aria-expanded', 'true'));
        if (!loaded) loadHistory();
        input.focus();
    };

    const close = () => {
        panel.hidden = true;
        if (floatLauncher) floatLauncher.hidden = false;
        lockScroll(false);
        document.querySelectorAll('[data-chat-open]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
        if (opener && typeof opener.focus === 'function' && opener.isConnected) opener.focus();
        opener = null;
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-chat-open]');
        if (!trigger) return;
        event.preventDefault();
        panel.hidden ? open(trigger) : close();
    });

    panel.querySelector('[data-chat-close]').addEventListener('click', close);

    document.addEventListener('keydown', (event) => {
        // Esc closes — unless a modal (search / quote dialog) is on top and handles it.
        if (event.key === 'Escape' && !panel.hidden && !document.querySelector('dialog[open]')) {
            event.preventDefault();
            close();
        }
    });

    mobile.addEventListener('change', () => lockScroll(!panel.hidden));
}
