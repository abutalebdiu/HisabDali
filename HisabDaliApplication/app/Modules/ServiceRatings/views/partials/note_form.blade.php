{{--
    M81.12 One step with words, folded away: many of them can stand on a page, and only the one that was sent shows its errors. Needs $form (a word of
    its own on the page), $action, $title, $button; also $help, $name (note), $label, $limits ([least, most]), $reasons (key => words), $tone
    (danger, primary, plain). Added by hand (batch 24).
--}}
@php
    use App\Modules\ServiceRatings\Support\RatingRules;
    $name ??= 'note'; $reasons ??= null; $tone ??= 'plain'; [$least, $most] = $limits ?? (array) RatingRules::get('note'); $mine = old('form') === $form;
@endphp
<details @if ($mine && $errors->any()) open @endif class="scroll-mt-24">
    <summary class="flex min-h-10 cursor-pointer items-center text-sm font-medium {{ $tone === 'danger' ? 'text-red-700' : 'text-gray-700' }}">{{ $title }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-2 max-w-xl space-y-3" novalidate>
        @csrf
        <input type="hidden" name="form" value="{{ $form }}">
        @isset($help)<p class="help">{{ $help }}</p>@endisset
        @if ($reasons !== null)
            <div>
                <label for="{{ $form }}_reason" class="label">{{ __('service_rating.fields.reason') }}</label>
                <select id="{{ $form }}_reason" name="reason" class="input" required><option value="">{{ __('ui.select_one') }}</option>@foreach ($reasons as $key => $words)<option value="{{ $key }}" @selected(($mine ? old('reason') : ($reason ?? null)) === $key)>{{ $words }}</option>@endforeach</select>
                @if ($mine)@error('reason')<p class="error">{{ $message }}</p>@enderror @endif
            </div>
        @endif
        <div>
            <label for="{{ $form }}_{{ $name }}" class="label">{{ $label ?? __('service_rating.fields.'.$name) }}</label>
            <textarea id="{{ $form }}_{{ $name }}" name="{{ $name }}" rows="3" minlength="{{ $least }}" maxlength="{{ $most }}" class="input" required>{{ $mine ? old($name) : '' }}</textarea>
            @if ($mine)@error($name)<p class="error">{{ $message }}</p>@enderror @endif
        </div>
        <button type="submit" class="{{ ['danger' => 'btn-danger', 'primary' => 'btn-primary', 'plain' => 'btn-secondary'][$tone] }}">{{ $button }}</button>
    </form>
</details>
