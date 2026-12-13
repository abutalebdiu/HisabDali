{{--
    M26.07 "ব্যবসার সব তথ্য" for the Owner (PG-W21 → এক্সপোর্ট, /panel/data-exports). Written by
    hand: Excel or complete ZIP, the photos switch with the size estimate (MSG-M26.07-13), the
    heading language, "কোড পাঠান" to the Owner's own number (MSG-M26.07-16), the code and
    "তৈরি করুন"; then the last 5 files with per-part download behind MSG-M26.07-06.
    One column on a phone; a two-column card on wider screens.
--}}
<x-layouts.panel :title="__('data_exports.biz.title', ['business' => $business->name])">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('data_exports.biz.title', ['business' => $business->name]) }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('data_exports.biz.intro') }}</p>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="card">
            @if ($open)
                <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ __('data_exports.msg.already_running') }}</p>
            @else
                <form method="POST" action="{{ route('panel.data_exports.code') }}" class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    @csrf
                    <p class="text-sm text-gray-600">{{ $codeWaiting ? __('data_exports.biz.code_waiting') : __('data_exports.biz.code_to', ['mobile' => $mobile]) }}</p>
                    <button type="submit" class="btn-secondary h-10 justify-center">{{ __('data_exports.biz.send_code') }}</button>
                </form>

                <form method="POST" action="{{ route('panel.data_exports.store') }}" class="space-y-4">
                    @csrf
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-700">{{ __('data_exports.fields.format') }}</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            @foreach (__('data_exports.options.format') as $key => $label)
                                <label class="flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-sm">
                                    <input type="radio" name="format" value="{{ $key }}" @checked(old('format', 'xlsx') === $key)> {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-gray-500">{{ __('data_exports.help.format') }}</p>
                        @error('format')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    </fieldset>

                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="include_attachments" value="1" class="mt-1" @checked(old('include_attachments'))>
                        <span>
                            {{ __('data_exports.fields.include_attachments') }}
                            <span class="block text-xs text-gray-500">{{ __('data_exports.help.include_attachments') }}</span>
                            <span class="block text-xs text-amber-800">{{ __('data_exports.msg.size_estimate', ['size' => $estimate]) }}</span>
                        </span>
                    </label>
                    @error('include_attachments')<p class="text-sm text-red-700">{{ $message }}</p>@enderror

                    <label class="block">
                        <span class="text-sm text-gray-700">{{ __('data_exports.fields.language') }}</span>
                        <select name="language" class="input mt-1">
                            @foreach (__('data_exports.options.language') as $key => $label)
                                <option value="{{ $key }}" @selected(old('language', app()->getLocale()) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="block">
                        <span class="text-sm text-gray-700">{{ __('data_exports.fields.verification_token') }}</span>
                        <input type="text" name="verification_token" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="input mt-1 tracking-widest" required>
                        <span class="mt-1 block text-xs text-gray-500">{{ __('data_exports.help.verification_code') }}</span>
                        @error('verification_token')<span class="mt-1 block text-sm text-red-700">{{ $message }}</span>@enderror
                    </label>

                    <button type="submit" class="btn-primary h-11 w-full justify-center sm:w-auto">{{ __('data_exports.biz.make') }}</button>
                </form>
            @endif
        </div>

        <div class="card">
            <h2 class="font-semibold text-gray-900">{{ __('data_exports.biz.previous') }}</h2>
            @include('data_exports::partials._list', ['exports' => $exports, 'linkRoute' => 'panel.data_exports.link', 'cancelRoute' => 'panel.data_exports.cancel'])
        </div>
    </div>
</x-layouts.panel>
