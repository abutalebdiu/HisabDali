{{--
    M01.07 "মতামত পাঠান" in the web panel (PG-A67 feedback form, FR-M01.07-08), added by hand.
    Kind (সমস্যা / পরামর্শ / প্রশ্ন), the message (10–1000 characters), optional 1–5 stars,
    "আমাকে ফোন করুন", and "ফোনের তথ্যও পাঠান" (ticked by default; "কী যাবে দেখুন" lists exactly what
    goes — BR-M01.07-05: no amounts, names or entry contents). The page and module of the "?" link
    ride along as hidden fields. No photo (OI-136). A daily limit applies (BR-M01.07-04).
--}}
@php
    use App\Support\Display;
    use App\Modules\Help\Models\Feedback;
    use App\Modules\Help\Support\HelpSettings;
    use App\Modules\Help\Support\Screens;
    [$min, $max] = HelpSettings::range('feedback.message');
    $picked = old('category', $category);
@endphp

<x-layouts.panel :title="__('feedback.new')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('feedback.new') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('feedback.form_intro') }}</p>

    <form method="POST" action="{{ route('panel.feedback.store') }}" class="card space-y-5" data-confirm-leave="{{ __('feedback.discard_confirm') }}">
        @csrf
        @if ($screen)
            <input type="hidden" name="screen_key" value="{{ $screen }}">
            <p class="text-xs text-gray-500">{{ __('feedback.from_page', ['page' => Screens::label($screen)]) }}</p>
        @endif
        @if ($module)<input type="hidden" name="module_key" value="{{ $module }}">@endif

        <fieldset>
            <legend class="label">{{ __('feedback.fields.category') }} <span class="text-red-600">*</span></legend>
            <div class="flex flex-wrap gap-2 mt-1">
                @foreach ([Feedback::BUG, Feedback::IDEA, Feedback::QUESTION] as $kind)
                    <label class="inline-flex items-center gap-2 rounded-full border border-gray-300 px-3 py-1.5 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                        <input type="radio" name="category" value="{{ $kind }}" @checked($picked === $kind) required class="text-emerald-600">
                        {{ __('feedback.options.category.'.$kind) }}
                    </label>
                @endforeach
            </div>
            @error('category')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
        </fieldset>

        <x-form.textarea name="message" :label="__('feedback.fields.message')" required minlength="{{ $min }}" maxlength="{{ $max }}" :help="Display::number($min).'–'.Display::number($max)" />

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="rating" class="label">{{ __('feedback.fields.rating') }}</label>
                <select id="rating" name="rating" class="input">
                    <option value="">{{ __('feedback.no_rating') }}</option>
                    @foreach (range(5, 1) as $star)
                        <option value="{{ $star }}" @selected((string) old('rating') === (string) $star)>{{ str_repeat('★', $star) }} {{ __('feedback.stars', ['count' => Display::number($star)]) }}</option>
                    @endforeach
                </select>
                @error('rating')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <x-form.checkbox name="callback_requested" :label="__('feedback.fields.callback_requested')" />
        </div>

        <div>
            <x-form.checkbox name="include_diagnostics" :label="__('feedback.fields.include_diagnostics')" :checked="true" :help="__('feedback.web_diagnostics_note')" />
            <details class="mt-2 text-sm">
                <summary class="cursor-pointer text-emerald-700">{{ __('feedback.show_what_goes') }}</summary>
                <dl class="mt-2 grid grid-cols-[auto,1fr] gap-x-4 gap-y-1 text-gray-700">
                    @if ($screen)<dt class="text-gray-500">{{ __('feedback.fields.screen_key') }}</dt><dd>{{ $screen }}</dd>@endif
                    @if ($module)<dt class="text-gray-500">{{ __('feedback.fields.module_key') }}</dt><dd>{{ $module }}</dd>@endif
                    @foreach ($diagnostics as $key => $value)
                        <dt class="text-gray-500">{{ $key }}</dt><dd>{{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</dd>
                    @endforeach
                </dl>
            </details>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="btn-primary">{{ __('feedback.send') }}</button>
            <a href="{{ route('panel.feedback.index') }}" class="btn-secondary" onclick="return confirm(@js(__('feedback.discard_confirm')))">{{ __('ui.cancel') }}</a>
            <span class="text-xs text-gray-500">{{ __('feedback.left_today', ['count' => Display::number($leftToday)]) }}</span>
        </div>
    </form>
</x-layouts.panel>
