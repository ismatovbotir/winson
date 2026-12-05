{{--
    One recipient row = its own form ($recipient null → "add" form). Errors use the
    "recipient" bag and only show in the row named by session('recipient_form'),
    so old input never leaks into the other rows.
--}}
@php
    $isNew = $recipient === null;
    $key = $isNew ? 'new' : (string) $recipient->id;
    $mine = session('recipient_form') === $key;
    $bag = $mine ? $errors->getBag('recipient') : new \Illuminate\Support\MessageBag;
    $val = fn ($field, $default) => $mine ? old($field, $default) : $default;
    $role = $val('role', $recipient?->role ?? 'orders');
    $events = $mine ? (array) old('events', []) : ($recipient?->events ?? \App\Models\TelegramRecipient::ROLE_EVENTS[$role]);
    $active = $mine ? (bool) old('is_active') : ($recipient?->is_active ?? true);
    $formId = 'recipient-'.$key;
    $input = 'w-full rounded-md border border-line bg-white px-3 py-2 text-sm text-ink shadow-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30';
@endphp

<form id="{{ $formId }}" method="POST" data-recipient-form
    action="{{ $isNew ? route('admin.settings.telegram.recipients.store') : route('admin.settings.telegram.recipients.update', $recipient) }}"
    @class(['rounded-lg border p-4', 'border-dashed border-accent/60 bg-accent-soft/40' => $isNew, 'border-line bg-white' => ! $isNew && $active, 'border-line bg-canvas opacity-75' => ! $isNew && ! $active])>
    @csrf
    @unless ($isNew) @method('PUT') @endunless

    <div class="grid gap-3 sm:grid-cols-[1fr_1fr_12rem]">
        <label class="flex flex-col gap-1 text-xs font-medium text-ink-soft">{{ __('admin.tg_recipients.name') }}
            <input name="name" value="{{ $val('name', $recipient?->name) }}" required maxlength="100" class="{{ $input }}">
        </label>
        <label class="flex flex-col gap-1 text-xs font-medium text-ink-soft">{{ __('admin.tg_recipients.chat_id') }}
            <input name="chat_id" value="{{ $val('chat_id', $recipient?->chat_id) }}" required maxlength="40" inputmode="numeric" placeholder="123456789 / -100…" class="{{ $input }} font-mono">
        </label>
        <label class="flex flex-col gap-1 text-xs font-medium text-ink-soft">{{ __('admin.tg_recipients.role') }}
            <select name="role" data-role class="{{ $input }}">
                @foreach (\App\Models\TelegramRecipient::ROLES as $r)
                    <option value="{{ $r }}" @selected($role === $r)>{{ __('admin.tg_recipients.roles.'.$r) }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <fieldset class="mt-4">
        <legend class="mb-2 text-xs font-medium text-ink-soft">{{ __('admin.tg_recipients.events_label') }}</legend>
        <div class="flex flex-wrap gap-2">
            @foreach (\App\Models\TelegramRecipient::EVENTS as $event)
                <label class="flex cursor-pointer items-center gap-2 rounded-full border border-line bg-white px-3 py-1.5 text-xs text-ink transition has-[:checked]:border-accent has-[:checked]:bg-accent-soft has-[:checked]:text-navy">
                    <input type="checkbox" name="events[]" value="{{ $event }}" @checked(in_array($event, $events, true)) class="rounded border-line">
                    {{ __('admin.tg_recipients.events.'.$event) }}
                </label>
            @endforeach
        </div>
    </fieldset>

    @if ($bag->any())
        <ul class="mt-3 list-inside list-disc text-xs font-medium text-red-600" role="alert">
            @foreach ($bag->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    @endif

    <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-line/70 pt-3">
        <label class="flex items-center gap-2 text-sm text-ink">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked($active) class="rounded border-line">
            {{ __('admin.tg_recipients.active') }}
        </label>

        <div class="ml-auto flex flex-wrap items-center gap-4">
            @unless ($isNew)
                <button form="{{ $formId }}-test" class="text-sm font-medium text-accent-ink hover:text-navy">✉ {{ __('admin.tg_recipients.test') }}</button>
                <button form="{{ $formId }}-delete" class="text-sm font-medium text-red-600 hover:text-red-800">{{ __('admin.common.delete') }}</button>
            @endunless
            <button type="submit" class="rounded-md bg-navy px-4 py-1.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-soft">
                {{ $isNew ? '+ '.__('admin.tg_recipients.add') : __('admin.tg_recipients.save') }}
            </button>
        </div>
    </div>
</form>

@unless ($isNew)
    {{-- Separate forms (no nesting), triggered by the buttons above via form="…". --}}
    <form id="{{ $formId }}-test" method="POST" action="{{ route('admin.settings.telegram.recipients.test', $recipient) }}" class="hidden">@csrf</form>
    <form id="{{ $formId }}-delete" method="POST" action="{{ route('admin.settings.telegram.recipients.destroy', $recipient) }}" class="hidden"
        onsubmit="return confirm(@js(__('admin.common.confirm_delete')))">@csrf @method('DELETE')</form>
@endunless
