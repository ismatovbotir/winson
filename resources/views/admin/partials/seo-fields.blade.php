{{--
    SEO card for any model with meta_title_{uz,ru} / meta_description_{uz,ru}
    (or other column names via $titleField / $descriptionField).
    $fallback = ['uz' => ['title' => …, 'description' => …], 'ru' => …] is
    what the page uses when a field is left empty — shown as the placeholder
    and in the live Google preview. $path = page path shown in the preview.
    $aiUrl (optional) = endpoint for the "✨ AI" button: it posts the whole form and
    gets {fields: {meta_title_uz, …}} back; fields are filled, not saved.
--}}
@php
    $titleField ??= 'meta_title';
    $descriptionField ??= 'meta_description';
    $fallback ??= [];
    $path ??= '';
    $aiUrl ??= null;
    $host = parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost();
    $input = 'w-full rounded-md border border-line bg-white px-3 py-2 text-sm text-ink shadow-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30';
@endphp

<x-admin.card :title="__('admin.seo.card_title')" data-seo-card>
    <p class="-mt-3 mb-5 text-xs text-ink-soft">{{ __('admin.seo.card_hint') }}</p>

    @if ($aiUrl)
        @php $aiReady = \App\Support\AiAssistant::seoAvailable(); @endphp
        <div class="-mt-2 mb-5 flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-accent/50 bg-accent-soft/40 px-4 py-3"
            data-seo-ai data-url="{{ $aiUrl }}"
            data-msg-working="{{ __('admin.seo.ai_working') }}" data-msg-done="{{ __('admin.seo.ai_done') }}"
            data-msg-error="{{ __('admin.seo.ai_error') }}" data-msg-throttle="{{ __('admin.seo.ai_throttle') }}"
            data-msg-need-name="{{ __('admin.seo.ai_need_name') }}">
            <button type="button" data-seo-ai-run @disabled(! $aiReady)
                class="inline-flex items-center gap-2 rounded-md bg-navy px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-deep disabled:cursor-not-allowed disabled:opacity-50">
                <svg class="h-4 w-4 text-accent" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l1.8 5.2L19 9l-5.2 1.8L12 16l-1.8-5.2L5 9l5.2-1.8zM19 14l.9 2.6 2.6.9-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9zM5 15l.7 1.8 1.8.7-1.8.7L5 20l-.7-1.8L2.5 17.5l1.8-.7z"/></svg>
                <span data-seo-ai-label>{{ __('admin.seo.ai_button') }}</span>
            </button>
            <p class="min-w-0 flex-1 text-xs text-ink-soft" data-seo-ai-status role="status" aria-live="polite">
                {{ $aiReady ? __('admin.seo.ai_hint') : __('admin.seo.ai_unavailable') }}
            </p>
            <button type="button" data-seo-ai-undo hidden class="text-xs font-semibold text-accent-ink underline-offset-2 hover:underline">{{ __('admin.seo.ai_undo') }}</button>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (['uz', 'ru'] as $lang)
            @php
                $t = $titleField.'_'.$lang;
                $d = $descriptionField.'_'.$lang;
                $fbTitle = $fallback[$lang]['title'] ?? '';
                $fbDesc = \Illuminate\Support\Str::limit(\App\Support\RichText::text($fallback[$lang]['description'] ?? ''), 160, '…');
            @endphp
            <div data-seo-preview class="min-w-0 space-y-4">
                <p class="font-mono text-xs uppercase tracking-wide text-ink-soft">{{ __('admin.common.lang_'.$lang) }}</p>

                <div class="flex flex-col gap-1.5">
                    <label for="f_{{ $t }}" class="flex justify-between text-sm font-medium text-ink">
                        {{ __('admin.seo.meta_title') }}
                        <span data-count="60" class="font-mono text-xs text-ink-soft"></span>
                    </label>
                    <input id="f_{{ $t }}" name="{{ $t }}" type="text" maxlength="255" value="{{ old($t, $model->{$t}) }}"
                        placeholder="{{ $fbTitle }}" data-seo-title data-fallback="{{ $fbTitle }}" class="{{ $input }}">
                    @error($t) <p class="text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="f_{{ $d }}" class="flex justify-between text-sm font-medium text-ink">
                        {{ __('admin.seo.meta_description') }}
                        <span data-count="160" class="font-mono text-xs text-ink-soft"></span>
                    </label>
                    <textarea id="f_{{ $d }}" name="{{ $d }}" rows="3" maxlength="500"
                        placeholder="{{ $fbDesc }}" data-seo-desc data-fallback="{{ $fbDesc }}" class="{{ $input }}">{{ old($d, $model->{$d}) }}</textarea>
                    @error($d) <p class="text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                </div>

                {{-- Google-style snippet preview --}}
                <div class="rounded-lg border border-line bg-white p-4 font-[Arial,sans-serif]" aria-hidden="true">
                    <p class="truncate text-xs text-[#202124]">{{ $host }} › {{ $lang }}{{ $path ? ' › '.trim(str_replace('/', ' › ', $path), ' ›') : '' }}</p>
                    <p data-preview-title class="mt-1 truncate text-lg leading-snug text-[#1a0dab]"></p>
                    <p data-preview-desc class="mt-1 line-clamp-2 text-sm leading-snug text-[#4d5156]"></p>
                </div>
            </div>
        @endforeach
    </div>
</x-admin.card>

@if ($aiUrl)
    <script>
        // "✨ AI": send the current form (unsaved edits included), fill the 4 SEO fields, offer undo.
        (() => {
            const box = document.querySelector('[data-seo-ai]');
            const run = box?.querySelector('[data-seo-ai-run]');
            if (!run || run.disabled) return;
            const form = box.closest('form');
            const status = box.querySelector('[data-seo-ai-status]');
            const undo = box.querySelector('[data-seo-ai-undo]');
            const label = box.querySelector('[data-seo-ai-label]');
            const idle = label.textContent;
            const names = ['meta_title_uz', 'meta_title_ru', 'meta_description_uz', 'meta_description_ru'];
            let previous = null;

            const setStatus = (text, error = false) => {
                status.textContent = text;
                status.classList.toggle('text-red-600', error);
                status.classList.toggle('text-ink-soft', !error);
            };
            const fill = (values) => names.forEach((n) => {
                const field = form.elements[n];
                field.value = values[n] ?? '';
                field.dispatchEvent(new Event('input')); // refresh counters + Google preview
            });

            run.addEventListener('click', async () => {
                if (!form.elements.name_uz.value.trim() || !form.elements.name_ru.value.trim()) {
                    setStatus(box.dataset.msgNeedName, true);
                    return;
                }
                const data = new FormData(form);
                data.delete('_method');
                ['image', 'gallery[]'].forEach((k) => data.delete(k)); // no uploads to the AI endpoint

                run.disabled = true;
                label.textContent = box.dataset.msgWorking;
                setStatus('');
                try {
                    const response = await fetch(box.dataset.url, { method: 'POST', headers: { Accept: 'application/json' }, body: data });
                    const json = await response.json().catch(() => ({}));
                    if (!response.ok || !json.ok) {
                        setStatus(response.status === 429 ? box.dataset.msgThrottle : (json.message || box.dataset.msgError), true);
                        return;
                    }
                    previous = Object.fromEntries(names.map((n) => [n, form.elements[n].value]));
                    fill(json.fields);
                    names.forEach((n) => {
                        form.elements[n].classList.add('ring-2', 'ring-accent/40');
                        setTimeout(() => form.elements[n].classList.remove('ring-2', 'ring-accent/40'), 2500);
                    });
                    setStatus(box.dataset.msgDone);
                    undo.hidden = false;
                } catch {
                    setStatus(box.dataset.msgError, true);
                } finally {
                    run.disabled = false;
                    label.textContent = idle;
                }
            });

            undo.addEventListener('click', () => {
                if (previous) fill(previous);
                previous = null;
                undo.hidden = true;
                setStatus('');
            });
        })();
    </script>
@endif

@once
    <script>
        (() => {
            const brand = ' — Winson';
            document.querySelectorAll('[data-seo-preview]').forEach((box) => {
                const title = box.querySelector('[data-seo-title]');
                const desc = box.querySelector('[data-seo-desc]');
                const pTitle = box.querySelector('[data-preview-title]');
                const pDesc = box.querySelector('[data-preview-desc]');

                const count = (field) => {
                    const badge = field.closest('.flex-col').querySelector('[data-count]');
                    const limit = +badge.dataset.count;
                    const len = field.value.length;
                    badge.textContent = len ? `${len} / ${limit}` : '';
                    badge.classList.toggle('text-red-600', len > limit);
                    badge.classList.toggle('text-ink-soft', len <= limit);
                };
                const update = () => {
                    const t = title.value.trim() || title.dataset.fallback;
                    pTitle.textContent = t.includes('Winson') ? t : t + brand;
                    const d = desc.value.trim() || desc.dataset.fallback;
                    pDesc.textContent = d.length > 160 ? d.slice(0, 157) + '…' : d;
                    count(title);
                    count(desc);
                };
                title.addEventListener('input', update);
                desc.addEventListener('input', update);
                update();
            });
        })();
    </script>
@endonce
