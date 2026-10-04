@extends('admin.layout')

@section('title', __('admin.products.title'))

@section('content')
    @include('admin.partials.page-header', [
        'title' => __('admin.products.title'),
        'action' => [
            'url' => route('admin.products.create', array_filter(['category' => request('category')])),
            'label' => __('admin.products.create'),
        ],
    ])

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2">
        <select name="category" onchange="this.form.submit()"
            class="rounded-md border border-line bg-white px-3 py-2 text-sm text-ink shadow-sm">
            <option value="">{{ __('admin.products.all_categories') }}</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((int) request('category') === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <noscript><button class="rounded-md border border-line px-3 py-2 text-sm">{{ __('admin.products.filter') }}</button></noscript>
        @if ($products->isNotEmpty())
            <p class="text-xs text-ink-soft">{{ __('admin.products.drag_hint') }}</p>
        @endif
    </form>

    {{-- Drag-and-drop order (pointer events → mouse + touch; ↑/↓ on the focused handle).
         One <tbody> per category: rows only move inside their category. --}}
    <div class="overflow-x-auto rounded-xl border border-line bg-white shadow-sm"
        data-sortable-table
        data-url="{{ route('admin.products.reorder') }}"
        data-msg-saved="{{ __('admin.products.order_saved') }}"
        data-msg-error="{{ __('admin.products.order_error') }}">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line bg-canvas-alt text-xs uppercase tracking-wide text-ink-soft">
                <tr>
                    <th class="w-20 px-3 py-3">{{ __('admin.products.order') }}</th>
                    <th class="px-4 py-3">{{ __('admin.common.name') }}</th>
                    <th class="hidden px-4 py-3 sm:table-cell">{{ __('admin.products.features') }}</th>
                    <th class="hidden px-4 py-3 text-right sm:table-cell">{{ __('admin.statistics.views_30d') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('admin.common.actions') }}</th>
                </tr>
            </thead>
            @forelse ($products->groupBy('category_id') as $group)
                <tbody data-sortable-group class="divide-y divide-line border-b border-line last:border-b-0">
                    <tr class="bg-canvas">
                        <th colspan="5" class="px-4 py-2 text-left font-mono text-[11px] font-semibold uppercase tracking-[0.14em] text-accent-ink">
                            {{ $group->first()->category?->name }} <span class="font-normal text-ink-soft">· {{ $group->count() }}</span>
                        </th>
                    </tr>
                    @foreach ($group as $product)
                        <tr data-sortable-row data-id="{{ $product->id }}" class="bg-white transition-shadow hover:bg-canvas data-[dragging]:relative data-[dragging]:z-10 data-[dragging]:bg-accent-soft data-[dragging]:shadow-lg">
                            <td class="px-3 py-3">
                                <button type="button" data-sortable-handle
                                    aria-label="{{ __('admin.products.drag_label', ['name' => $product->name_uz]) }}"
                                    class="flex cursor-grab touch-none items-center gap-2 rounded-md px-1.5 py-1 text-ink-soft select-none hover:bg-canvas-alt hover:text-navy focus:outline-none focus-visible:ring-2 focus-visible:ring-accent active:cursor-grabbing">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>
                                    <span data-sortable-position class="min-w-5 font-mono text-xs tabular-nums text-ink">{{ $loop->iteration }}</span>
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <img src="{{ $product->image_url }}" alt="" class="h-9 w-9 shrink-0 object-contain" draggable="false">
                                    <div>
                                        <a href="{{ route('admin.products.edit', $product) }}" class="whitespace-nowrap font-medium text-navy hover:text-accent-ink" draggable="false">{{ $product->name_uz }}</a>
                                        <p class="whitespace-nowrap font-mono text-xs text-ink-soft">{{ $product->slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden px-4 py-3 font-mono text-xs text-ink-soft sm:table-cell">{{ $product->feature_values_count ?: '—' }}</td>
                            <td class="hidden px-4 py-3 text-right font-mono tabular-nums text-ink sm:table-cell">{{ $product->views_30d }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('admin.products.edit', $product) }}" class="mr-3 text-sm font-medium text-accent-ink hover:text-navy">{{ __('admin.common.edit') }}</a>
                                @include('admin.partials.delete-button', ['action' => route('admin.products.destroy', $product)])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="5" class="px-4 py-8 text-center text-ink-soft">{{ __('admin.common.empty') }}</td></tr></tbody>
            @endforelse
        </table>
    </div>

    <p data-sortable-status role="status" aria-live="polite"
        class="pointer-events-none fixed right-4 bottom-4 z-50 rounded-lg bg-navy px-4 py-2.5 text-sm font-medium text-white opacity-0 shadow-lg transition-opacity"></p>

    <script>
        (() => {
            const table = document.querySelector('[data-sortable-table]');
            if (!table) return;
            const status = document.querySelector('[data-sortable-status]');
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            let hideTimer;

            const flash = (ok) => {
                status.textContent = ok ? table.dataset.msgSaved : table.dataset.msgError;
                status.classList.toggle('bg-navy', ok);
                status.classList.toggle('bg-red-600', !ok);
                status.classList.remove('opacity-0');
                clearTimeout(hideTimer);
                hideTimer = setTimeout(() => status.classList.add('opacity-0'), ok ? 1500 : 4000);
            };

            const rows = (group) => [...group.querySelectorAll('[data-sortable-row]')];
            const renumber = (group) => rows(group).forEach((row, i) => (row.querySelector('[data-sortable-position]').textContent = i + 1));

            const save = async (group, before) => {
                renumber(group);
                const ids = rows(group).map((r) => Number(r.dataset.id));
                if (ids.join() === before.join()) return;
                try {
                    const response = await fetch(table.dataset.url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ ids }),
                    });
                    if (!response.ok) throw new Error(String(response.status));
                    flash(true);
                } catch {
                    // Put the rows back as they were on the server.
                    before.forEach((id) => group.appendChild(group.querySelector(`[data-sortable-row][data-id="${id}"]`)));
                    renumber(group);
                    flash(false);
                }
            };

            // Pointer drag (mouse, touch, pen).
            table.addEventListener('pointerdown', (event) => {
                const handle = event.target.closest('[data-sortable-handle]');
                if (!handle || event.button !== 0) return;
                event.preventDefault();
                const row = handle.closest('[data-sortable-row]');
                const group = row.closest('[data-sortable-group]');
                const before = rows(group).map((r) => Number(r.dataset.id));
                // Listen on the document, not the handle: moving the row in the DOM drops pointer capture.
                row.dataset.dragging = '';
                document.body.style.userSelect = 'none';

                const move = (e) => {
                    if (e.pointerId !== event.pointerId) return;
                    const target = rows(group).find((r) => {
                        if (r === row) return false;
                        const box = r.getBoundingClientRect();
                        return e.clientY >= box.top && e.clientY <= box.bottom;
                    });
                    if (!target) return;
                    const box = target.getBoundingClientRect();
                    group.insertBefore(row, e.clientY < box.top + box.height / 2 ? target : target.nextElementSibling);
                };
                const end = (e) => {
                    if (e.pointerId !== event.pointerId) return;
                    document.removeEventListener('pointermove', move);
                    document.removeEventListener('pointerup', end);
                    document.removeEventListener('pointercancel', end);
                    document.body.style.userSelect = '';
                    delete row.dataset.dragging;
                    save(group, before);
                };
                document.addEventListener('pointermove', move);
                document.addEventListener('pointerup', end);
                document.addEventListener('pointercancel', end);
            });

            // Keyboard: ↑/↓ on the focused handle.
            table.addEventListener('keydown', (event) => {
                const handle = event.target.closest('[data-sortable-handle]');
                if (!handle || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
                event.preventDefault();
                const row = handle.closest('[data-sortable-row]');
                const group = row.closest('[data-sortable-group]');
                const before = rows(group).map((r) => Number(r.dataset.id));
                const sibling = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
                if (!sibling || !sibling.matches('[data-sortable-row]')) return;
                group.insertBefore(row, event.key === 'ArrowUp' ? sibling : sibling.nextElementSibling);
                handle.focus();
                save(group, before);
            });
        })();
    </script>
@endsection
