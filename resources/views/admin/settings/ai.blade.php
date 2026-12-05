@extends('admin.layout')

{{-- AI provider status (secrets stay in .env) + MCP access. --}}
@section('title', __('admin.settings.tabs.ai').' — '.__('admin.settings.title'))

@php
    $ai = config('services.ai');
    $mark = fn ($ok) => $ok ? '<span class="font-semibold text-accent-ink">✓</span>' : '<span class="font-semibold text-red-600">✗</span>';
@endphp

@section('content')
    @include('admin.partials.page-header', [
        'title' => __('admin.settings.title'),
        'subtitle' => __('admin.settings.subtitle'),
    ])

    @include('admin.settings._tabs')

    <x-admin.card :title="__('admin.settings.ai_title')">
        <p class="-mt-3 mb-5 text-xs text-ink-soft">{{ __('admin.settings.ai_hint') }}</p>

        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
            <div class="flex gap-2"><dd>{!! $mark((bool) $ai['base_url']) !!}</dd><dt>{{ __('admin.settings.ai_provider') }} <span class="font-mono text-xs text-ink-soft">AI_BASE_URL</span></dt></div>
            <div class="flex gap-2"><dd>{!! $mark((bool) $ai['model']) !!}</dd><dt>{{ __('admin.settings.ai_model') }}: <span class="font-mono text-xs">{{ $ai['model'] ?: '—' }}</span></dt></div>
            <div class="flex gap-2"><dd>{!! $mark((bool) $ai['api_key']) !!}</dd><dt>{{ __('admin.settings.ai_key') }} <span class="font-mono text-xs text-ink-soft">AI_API_KEY</span></dt></div>
        </dl>

        <p class="mt-5 rounded-lg border border-line bg-canvas p-4 text-sm"><span class="text-ink-soft">{{ __('admin.telegram.instructions') }}:</span>
            <code class="select-all font-mono text-navy">{{ \App\Support\AiAssistant::INSTRUCTIONS_FILE }}</code>
            · <a href="{{ route('admin.bot.instructions') }}" class="font-medium text-accent-ink hover:text-navy">{{ __('admin.nav.bot') }} →</a></p>
    </x-admin.card>

    @include('admin.settings._mcp')
@endsection
