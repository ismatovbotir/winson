@extends('admin.layout')

@php
    $title = $product->exists ? __('admin.products.edit') : __('admin.products.create');


    $input = 'w-full rounded-md border border-line bg-white px-3 py-2 text-sm text-ink shadow-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30';
@endphp

@section('title', $title)

@section('content')
    @include('admin.partials.page-header', ['title' => $title])

    @if ($product->exists && $product->category)
        <p class="-mt-4 mb-6 text-sm">
            <a href="{{ route('catalog.item', [$product->category, $product]) }}" target="_blank" class="font-medium text-accent-ink hover:text-navy">
                {{ __('admin.nav.view_site') }}
            </a>
        </p>
    @endif

    <form method="POST" enctype="multipart/form-data"
        action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}"
        class="space-y-6">
        @csrf
        @if ($product->exists) @method('PUT') @endif

        <x-admin.card>
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 [&>*]:min-w-0">
                <div class="flex flex-col gap-1.5 sm:col-span-2">
                    <label for="f_category_id" class="text-sm font-medium text-ink">{{ __('admin.products.category') }} <span class="text-accent-ink">*</span></label>
                    <select id="f_category_id" name="category_id" required class="{{ $input }}">
                        <option value=""></option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>


                <x-admin.field name="name_uz" :label="__('admin.common.name').' — '.__('admin.common.lang_uz')" :value="$product->name_uz" required />
                <x-admin.field name="name_ru" :label="__('admin.common.name').' — '.__('admin.common.lang_ru')" :value="$product->name_ru" required />
                <x-admin.field name="description_uz" :rows="5" :label="__('admin.common.description').' — '.__('admin.common.lang_uz')" :value="$product->description_uz" />
                <x-admin.field name="description_ru" :rows="5" :label="__('admin.common.description').' — '.__('admin.common.lang_ru')" :value="$product->description_ru" />
                {{-- Slug is never typed. New product: built from name_uz (live preview). Existing: kept as is
                     unless ↻ is pressed (sends regenerate_slug=1). The server (ProductController::uniqueSlug) decides. --}}
                <div class="flex flex-col gap-1.5">
                    <label for="f_slug" class="text-sm font-medium text-ink">{{ __('admin.common.slug') }}</label>
                    <div class="flex items-center overflow-hidden rounded-md border border-line bg-canvas-alt text-sm">
                        <span class="shrink-0 border-r border-line px-3 py-2 font-mono text-xs text-ink-soft">/catalog/…/</span>
                        <input id="f_slug" type="text" value="{{ $product->slug }}" disabled data-slug-preview
                            class="min-w-0 flex-1 cursor-not-allowed border-0 bg-transparent px-3 py-2 font-mono text-ink-soft focus:ring-0">
                        @if ($product->exists)
                            <input type="hidden" name="regenerate_slug" value="{{ old('regenerate_slug', '0') }}" data-slug-regenerate>
                            <button type="button" data-slug-refresh title="{{ __('admin.products.slug_refresh') }}" aria-label="{{ __('admin.products.slug_refresh') }}"
                                class="grid h-9 w-10 shrink-0 place-items-center border-l border-line bg-white text-navy transition hover:bg-accent-soft hover:text-accent-ink">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14.3-4.9L4 8M4 4v4h4M4 13a8 8 0 0 0 14.3 4.9L20 16m0 4v-4h-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        @endif
                    </div>
                    <p class="text-xs text-ink-soft">{{ $product->exists ? __('admin.products.slug_fixed') : __('admin.products.slug_auto') }}</p>
                    <p class="hidden text-xs font-medium text-amber-700" data-slug-pending>{{ __('admin.products.slug_pending') }}</p>
                    @error('slug') <p class="text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-admin.card>

        @include('admin.products._features')

        <x-admin.card :title="__('admin.products.images')">
            <div class="space-y-5">
                <x-admin.image-field :label="__('admin.products.cover')" :url="$product->exists ? $product->image_url : null" />

                <div>
                    <p class="mb-2 text-sm font-medium text-ink">{{ __('admin.products.gallery') }}</p>
                    @if ($product->exists && $product->images->isNotEmpty())
                        <div class="grid grid-cols-3 gap-3 sm:grid-cols-5">
                            @foreach ($product->images as $image)
                                <label class="group relative block cursor-pointer overflow-hidden rounded-lg border border-line bg-canvas-alt p-2 has-[:checked]:border-red-400 has-[:checked]:opacity-50">
                                    <img src="{{ $image->url }}" alt="" class="aspect-square w-full object-contain">
                                    <span class="mt-2 flex items-center gap-1.5 text-xs text-ink-soft">
                                        <input type="checkbox" name="remove_images[]" value="{{ $image->id }}" class="rounded border-line">
                                        {{ __('admin.products.gallery_remove') }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-ink-soft">{{ __('admin.products.gallery_empty') }}</p>
                    @endif
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="f_gallery" class="text-sm font-medium text-ink">{{ __('admin.products.gallery_upload') }}</label>
                    <input id="f_gallery" name="gallery[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp"
                        class="text-sm text-ink-soft file:mr-3 file:rounded-md file:border-0 file:bg-navy file:px-3 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-navy-soft">
                    <p class="text-xs text-ink-soft">{{ __('admin.products.gallery_hint') }}</p>
                </div>
            </div>
        </x-admin.card>

        @include('admin.partials.seo-fields', [
            'model' => $product,
            'aiUrl' => route('admin.products.seo-suggest'),
            'path' => $product->exists && $product->category ? 'catalog/'.$product->category->slug.'/'.$product->slug : 'catalog',
            'fallback' => collect(['uz', 'ru'])->mapWithKeys(fn ($l) => [$l => [
                'title' => $product->exists ? $product->{'name_'.$l}.($product->category ? ' — '.$product->category->{'name_'.$l} : '') : '',
                'description' => $product->{'description_'.$l},
            ]])->all(),
        ])

        @include('admin.partials.form-actions', ['cancel' => route('admin.products.index')])
    </form>

    <script>
        // Slug preview from the Uzbek name — same rules as Str::slug (the server's result is final).
        // New product: follows the name live. Existing: only after ↻ (then it follows the name too).
        (() => {
            const name = document.getElementById('f_name_uz');
            const preview = document.querySelector('[data-slug-preview]');
            const regenerate = document.querySelector('[data-slug-regenerate]');
            const refresh = document.querySelector('[data-slug-refresh]');
            const pending = document.querySelector('[data-slug-pending]');
            if (!name || !preview) return;
            const slugify = (text) => text
                .normalize('NFKD').replace(/[̀-ͯ]/g, '')
                .toLowerCase()
                .replace(/@/g, '-at-')
                .replace(/[^a-z0-9\s_-]+/g, '')
                .replace(/[\s_-]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .slice(0, 90);
            const live = () => !regenerate || regenerate.value === '1';
            const update = () => (preview.value = slugify(name.value));

            if (regenerate?.value === '1') {
                update(); // came back with validation errors after pressing ↻
                pending.classList.remove('hidden');
            }
            name.addEventListener('input', () => live() && update());
            refresh?.addEventListener('click', () => {
                regenerate.value = '1';
                update();
                pending.classList.toggle('hidden', preview.value === @js($product->slug));
            });
        })();
    </script>

@endsection
