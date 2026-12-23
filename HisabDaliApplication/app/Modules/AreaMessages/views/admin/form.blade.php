{{-- M22.05 Write a message, or change a draft. Needs $message (or null), $place, $placeName, $types. Added by hand (batch 18). --}}
@php
    use App\Modules\AreaMessages\Models\AreaMessage;
    $sendAt = $message?->send_at?->copy()->timezone('Asia/Dhaka');
    $ticked = \App\Support\TickBox::picked('business_types', $message?->business_types ?? []);
@endphp
<x-layouts.admin :title="$message === null ? __('area_messages.nav.create') : __('ui.edit')">
    @include('area_messages::partials.nav', ['active' => 'create'])
    <h1 class="mb-4 text-xl font-semibold">{{ $message === null ? __('area_messages.nav.create') : $message->title_bn }}</h1>
    <form method="POST" action="{{ $message === null ? route('admin.area_messages.store') : route('admin.area_messages.update', $message) }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        @if ($message)@method('PUT')@endif
        <input type="hidden" name="place" value="{{ $place }}">
        <p class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-900"><span>{{ __('area_messages.fields.place') }}: <strong>{{ $placeName }}</strong></span><a href="{{ route('admin.area_messages.place', $message ? ['message' => $message->id] : []) }}" class="underline">{{ __('area_messages.place.change') }}</a></p>
        @if ($errors->has('place'))<p class="error">{{ $errors->first('place') }}</p>@endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="kind" :label="__('area_messages.fields.kind')" :value="$message?->kind" required :options="__('area_messages.kinds')" :help="__('area_messages.help.kind')" />
            <x-form.select name="who" :label="__('area_messages.fields.who')" :value="$message?->who ?? AreaMessage::EVERYONE" required :options="__('area_messages.whos')" :help="__('area_messages.help.who')" />
        </div>
        <details @if ($ticked !== [] || $errors->has('business_types.*')) open @endif class="rounded-lg border border-gray-200 p-3">
            <summary class="cursor-pointer text-sm font-medium text-gray-700">{{ __('area_messages.fields.business_types') }}</summary>
            <p class="help mt-1">{{ __('area_messages.help.business_types') }}</p>
            {{ \App\Support\TickBox::mark('business_types') }}
            <div class="mt-2 grid max-h-64 gap-1 overflow-y-auto text-sm sm:grid-cols-2">
                @foreach ($types as $type)
                    <label class="flex items-start gap-2"><input type="checkbox" name="business_types[]" value="{{ $type->key }}" class="mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600" @checked(in_array($type->key, $ticked, true))> <span>{{ $type->label() }}</span></label>
                @endforeach
            </div>
            @error('business_types.*')<p class="error">{{ __('area_messages.errors.types') }}</p>@enderror
        </details>

        <x-form.text name="title_bn" :label="__('area_messages.fields.title_bn')" :value="$message?->title_bn" required maxlength="100" />
        <x-form.textarea name="body_bn" :label="__('area_messages.fields.body_bn')" :value="$message?->body_bn" required maxlength="480" rows="4" />
        <x-form.text name="title_en" :label="__('area_messages.fields.title_en')" :value="$message?->title_en" maxlength="100" :help="__('area_messages.help.english')" />
        <x-form.textarea name="body_en" :label="__('area_messages.fields.body_en')" :value="$message?->body_en" maxlength="480" rows="4" />
        <x-form.text name="link" :label="__('area_messages.fields.link')" :value="$message?->link" maxlength="300" :help="__('area_messages.help.link')" />

        <fieldset class="rounded-lg border border-gray-200 p-3">
            <legend class="px-1 text-sm font-medium text-gray-700">{{ __('area_messages.sms') }}</legend>
            <p class="help">{{ __('area_messages.help.sms') }}</p>
            <x-form.checkbox name="by_sms" :label="__('area_messages.fields.by_sms')" :checked="(bool) $message?->by_sms" />
            <div class="mt-3 space-y-4">
                <x-form.textarea name="sms_bn" :label="__('area_messages.fields.sms_bn')" :value="$message?->sms_bn" maxlength="480" rows="3" :help="__('area_messages.help.sms_bn')" />
                <x-form.textarea name="sms_en" :label="__('area_messages.fields.sms_en')" :value="$message?->sms_en" maxlength="480" rows="2" />
            </div>
            <x-form.checkbox name="at_night" :label="__('area_messages.fields.at_night')" :checked="(bool) $message?->at_night" :help="__('area_messages.help.at_night')" />
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.date name="send_day" :label="__('area_messages.fields.send_day')" :value="$sendAt?->toDateString()" :help="__('area_messages.help.send_at')" />
            <x-form.text type="time" name="send_time" :label="__('area_messages.fields.send_time')" :value="$sendAt?->format('H:i')" />
        </div>
        <div class="flex gap-2">
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('area_messages.save') }}</button>
            <a href="{{ $message ? route('admin.area_messages.show', $message) : route('admin.area_messages.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
