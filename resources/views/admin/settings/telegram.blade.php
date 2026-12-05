@extends('admin.layout')

{{-- Settings → Telegram (TelegramSettingsController). Secrets live in .env and are never printed. --}}
@section('title', __('admin.settings.tabs.telegram').' — '.__('admin.settings.title'))

@php
    $tg = config('services.telegram');
    $configured = (bool) $tg['bot_token'];
    $bot = ($me['ok'] ?? false) ? $me['result'] : null;
    $hook = ($webhook['ok'] ?? false) ? $webhook['result'] : null;
    $expected = \App\Support\Telegram::webhookUrl();
    $https = \App\Support\Telegram::webhookUrlIsHttps();
    $mark = fn ($ok) => $ok ? '<span class="font-semibold text-accent-ink">✓</span>' : '<span class="font-semibold text-red-600">✗</span>';
    $btn = 'rounded-md px-4 py-2 text-sm font-semibold shadow-sm transition disabled:cursor-not-allowed disabled:opacity-50';
@endphp

@section('content')
    @include('admin.partials.page-header', [
        'title' => __('admin.settings.title'),
        'subtitle' => __('admin.settings.subtitle'),
    ])

    @include('admin.settings._tabs')

    <div class="space-y-6">
        {{-- Bot status --}}
        <x-admin.card :title="__('admin.telegram.bot_title')">
            <p class="-mt-3 mb-5 text-xs text-ink-soft">{{ __('admin.telegram.bot_hint') }}</p>

            @if ($configured)
                <div class="mb-5 flex items-center gap-4 rounded-lg bg-navy-deep px-4 py-3 text-canvas">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-accent/15 font-mono text-lg text-accent">✈</span>
                    @if ($bot)
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-white">{{ $bot['first_name'] ?? '—' }}</p>
                            <a href="https://t.me/{{ $bot['username'] }}" target="_blank" rel="noopener" class="font-mono text-sm text-accent hover:text-white">{{ '@'.$bot['username'] }}</a>
                        </div>
                        <span class="ml-auto font-mono text-[11px] uppercase tracking-widest text-canvas/50">id {{ $bot['id'] }}</span>
                    @else
                        <p class="text-sm text-red-300">{{ __('admin.telegram.bot_unreachable') }} @if ($me['description'] ?? null)<span class="font-mono text-xs">({{ $me['description'] }})</span>@endif</p>
                    @endif
                </div>
            @endif

            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div class="flex gap-2"><dd>{!! $mark($configured) !!}</dd><dt><span class="font-mono text-xs">TELEGRAM_BOT_TOKEN</span> — {{ $configured ? __('admin.telegram.is_set') : __('admin.telegram.not_set') }}</dt></div>
                <div class="flex gap-2"><dd>{!! $mark((bool) $tg['webhook_secret']) !!}</dd><dt><span class="font-mono text-xs">TELEGRAM_WEBHOOK_SECRET</span> — {{ $tg['webhook_secret'] ? __('admin.telegram.is_set') : __('admin.telegram.secret_derived') }}</dt></div>
                <div class="flex gap-2"><dd>{!! $mark((bool) $tg['bot_username']) !!}</dd><dt><span class="font-mono text-xs">TELEGRAM_BOT_USERNAME</span> — {{ $tg['bot_username'] ? '@'.ltrim($tg['bot_username'], '@') : __('admin.telegram.not_set') }}</dt></div>
                <div class="flex gap-2"><dd>{!! $mark((bool) $tg['admin_chat_id']) !!}</dd><dt><span class="font-mono text-xs">TELEGRAM_ADMIN_CHAT_ID</span> <span class="text-xs text-ink-soft">({{ __('admin.telegram.fallback_chat_hint') }})</span></dt></div>
            </dl>

            <p class="mt-5 rounded-lg border border-line bg-canvas p-4 text-sm"><span class="text-ink-soft">{{ __('admin.telegram.mini_app') }}:</span>
                <code class="select-all font-mono text-navy">{{ route('tg.entry') }}</code></p>
        </x-admin.card>

        {{-- Webhook --}}
        <x-admin.card :title="__('admin.telegram.webhook_title')">
            <p class="-mt-3 mb-5 text-xs text-ink-soft">{{ __('admin.telegram.webhook_hint') }}</p>

            @unless ($https)
                <p class="mb-5 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">⚠ {{ __('admin.telegram.not_https', ['url' => $expected]) }}</p>
            @endunless

            <dl class="space-y-2 text-sm">
                <div class="flex flex-wrap gap-x-2"><dt class="text-ink-soft">{{ __('admin.telegram.webhook_expected') }}:</dt><dd><code class="select-all font-mono text-navy">{{ $expected }}</code></dd></div>
                @if ($configured)
                    <div class="flex flex-wrap gap-x-2"><dt class="text-ink-soft">{{ __('admin.telegram.webhook_current') }}:</dt>
                        <dd>@if ($hook && $hook['url'])<code class="font-mono text-navy">{{ $hook['url'] }}</code>@elseif ($hook)<span class="font-semibold text-red-600">{{ __('admin.telegram.webhook_none') }}</span>@else — @endif</dd></div>
                    @if ($hook)
                        <div class="flex flex-wrap gap-x-2"><dt class="text-ink-soft">{{ __('admin.telegram.pending') }}:</dt><dd class="font-mono">{{ $hook['pending_update_count'] ?? 0 }}</dd></div>
                        @if (! empty($hook['last_error_date']))
                            <div class="flex flex-wrap gap-x-2 text-red-700"><dt>{{ __('admin.telegram.last_error') }}:</dt>
                                <dd>{{ \Illuminate\Support\Carbon::createFromTimestamp($hook['last_error_date'])->timezone(config('app.timezone'))->format('d.m.Y H:i') }} — {{ $hook['last_error_message'] ?? '' }}</dd></div>
                        @endif
                        @if ($hook['url'] && $hook['url'] !== $expected)
                            <p class="text-amber-800">⚠ {{ __('admin.telegram.webhook_mismatch') }}</p>
                        @endif
                    @endif
                @endif
            </dl>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('admin.settings.telegram.setup') }}">
                    @csrf
                    <button class="{{ $btn }} bg-navy text-white hover:bg-navy-soft" @disabled(! $configured || ! $https)>{{ __('admin.telegram.run_setup') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.settings.telegram.webhook') }}">
                    @csrf
                    <button class="{{ $btn }} border border-line bg-white text-navy hover:border-accent" @disabled(! $configured || ! $https)>{{ __('admin.telegram.set_webhook') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.settings.telegram.webhook.delete') }}" onsubmit="return confirm(@js(__('admin.telegram.delete_webhook_confirm')))">
                    @csrf
                    @method('DELETE')
                    <button class="text-sm font-medium text-red-600 hover:text-red-800 disabled:opacity-50" @disabled(! $configured)>{{ __('admin.telegram.delete_webhook') }}</button>
                </form>
            </div>
        </x-admin.card>

        {{-- Web App (tg_store_url) --}}
        <form method="POST" action="{{ route('admin.settings.telegram.update') }}">
            @csrf
            @method('PUT')
            @include('admin.settings._groups')
            @include('admin.partials.form-actions')
        </form>

        {{-- Notification recipients --}}
        <x-admin.card :title="__('admin.tg_recipients.title')" id="recipients" class="scroll-mt-6">
            <p class="-mt-3 mb-4 text-xs text-ink-soft">{{ __('admin.tg_recipients.hint') }}</p>
            <p class="mb-5 rounded-lg border border-line bg-canvas p-4 text-xs leading-relaxed text-ink-soft">ℹ {{ __('admin.tg_recipients.how_to') }}
                <br><span class="mt-1 inline-block">{{ __('admin.tg_recipients.roles_hint') }}</span></p>

            <div class="space-y-3">
                @forelse ($recipients as $recipient)
                    @include('admin.settings._recipient-form', ['recipient' => $recipient])
                @empty
                    <p class="text-sm text-ink-soft">{{ __('admin.tg_recipients.empty') }}</p>
                @endforelse

                @include('admin.settings._recipient-form', ['recipient' => null])
            </div>
        </x-admin.card>
    </div>

    {{-- Changing the role on the "add" form pre-ticks that role's default events. --}}
    <script>
        (() => {
            const defaults = @json(\App\Models\TelegramRecipient::ROLE_EVENTS);
            const form = document.getElementById('recipient-new');
            form?.querySelector('[data-role]')?.addEventListener('change', (e) => {
                const wanted = defaults[e.target.value] || [];
                form.querySelectorAll('input[name="events[]"]').forEach((box) => { box.checked = wanted.includes(box.value); });
            });
        })();
    </script>
@endsection
