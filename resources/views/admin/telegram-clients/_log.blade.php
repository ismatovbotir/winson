{{-- Full message log: every incoming update and every bot message, newest first. --}}
@php
    $roleStyle = [
        'user' => ['label' => __('admin.tg_clients.roles.user'), 'class' => 'bg-navy text-white'],
        'assistant' => ['label' => __('admin.tg_clients.roles.assistant'), 'class' => 'bg-accent-soft text-accent-ink'],
        'bot' => ['label' => __('admin.tg_clients.roles.bot'), 'class' => 'bg-canvas-alt text-ink-soft'],
    ];
@endphp

<div class="flex flex-wrap gap-1.5 text-xs">
    <a href="{{ route('admin.telegram-clients.show', [$client, 'tab' => 'log']) }}" @class(['rounded-full border px-2.5 py-1', 'border-navy bg-navy text-white' => ! $type, 'border-line bg-white text-ink-soft hover:border-accent' => $type])>{{ __('admin.tg_clients.all_types') }}</a>
    @foreach ($typeCounts as $t => $n)
        <a href="{{ route('admin.telegram-clients.show', [$client, 'tab' => 'log', 'type' => $t]) }}" @class(['rounded-full border px-2.5 py-1', 'border-navy bg-navy text-white' => $type === $t, 'border-line bg-white text-ink-soft hover:border-accent' => $type !== $t])>
            {{ __('admin.tg_clients.types.'.$t) }} <span class="font-mono opacity-70">{{ $n }}</span>
        </a>
    @endforeach
</div>

<div class="overflow-x-auto rounded-xl border border-line bg-white shadow-sm">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-line bg-canvas-alt text-xs uppercase tracking-wide text-ink-soft">
            <tr>
                <th class="whitespace-nowrap px-4 py-2.5">{{ __('admin.tg_clients.time') }}</th>
                <th class="px-4 py-2.5">{{ __('admin.tg_clients.from') }}</th>
                <th class="px-4 py-2.5">{{ __('admin.tg_clients.type') }}</th>
                <th class="px-4 py-2.5">{{ __('admin.tg_clients.content') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line align-top">
            @forelse ($log as $m)
                <tr class="hover:bg-canvas">
                    <td class="whitespace-nowrap px-4 py-2.5 font-mono text-xs text-ink-soft">{{ $m->created_at?->format('d.m.Y H:i') }}</td>
                    <td class="whitespace-nowrap px-4 py-2.5">
                        <span class="rounded px-1.5 py-0.5 text-[11px] font-semibold {{ $roleStyle[$m->role]['class'] ?? '' }}">{{ $roleStyle[$m->role]['label'] ?? $m->role }}</span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-2.5"><span class="font-mono text-xs text-ink-soft">{{ __('admin.tg_clients.types.'.$m->type) }}</span></td>
                    <td class="min-w-[16rem] whitespace-pre-line px-4 py-2.5 text-ink">{{ \Illuminate\Support\Str::limit($m->text, 600) }}@if ($m->telegram_conversation_id)<span class="ml-1 font-mono text-[10px] text-ink-soft">#{{ $m->telegram_conversation_id }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-ink-soft">{{ __('admin.tg_clients.no_messages') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div>{{ $log->links() }}</div>
