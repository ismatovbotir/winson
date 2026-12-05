{{-- Settings sub-pages; same look as the chatbot tabs (admin/bot/_tabs). --}}
<nav class="mb-6 flex flex-wrap gap-1 rounded-lg border border-line bg-white p-1 shadow-sm sm:inline-flex">
    @foreach ([
        'admin.settings.edit' => ['general', 'admin.settings.edit|admin.settings.update'],
        'admin.settings.seo' => ['seo', 'admin.settings.seo*'],
        'admin.settings.telegram' => ['telegram', 'admin.settings.telegram*'],
        'admin.settings.ai' => ['ai', 'admin.settings.ai'],
    ] as $route => [$label, $pattern])
        @php $active = request()->routeIs(...explode('|', $pattern)); @endphp
        <a href="{{ route($route) }}" @if ($active) aria-current="page" @endif
            @class(['rounded-md px-3 py-1.5 text-sm font-medium transition', 'bg-navy text-white' => $active, 'text-ink-soft hover:bg-canvas-alt hover:text-navy' => ! $active])>{{ __('admin.settings.tabs.'.$label) }}</a>
    @endforeach
</nav>
