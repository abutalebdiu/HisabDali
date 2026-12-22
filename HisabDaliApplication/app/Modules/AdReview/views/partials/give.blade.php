{{-- M80.08 Hide the ads of a person or shut them out. Needs $action, $heading, $button, optional $help. Added by hand (batch 20). --}}
<form method="POST" action="{{ $action }}" class="card space-y-3" novalidate>
    @csrf
    <h2 class="font-semibold">{{ $heading }}</h2>
    @isset($help)<p class="help">{{ $help }}</p>@endisset
    <fieldset class="space-y-2 text-sm">
        <legend class="label">{{ __('ad_review.person.kind') }}</legend>
        @foreach (\App\Modules\AdReview\Support\AdSanctions::BY_HAND as $kind)
            <label class="flex items-start gap-2"><input type="radio" name="kind" value="{{ $kind }}" class="mt-1" @checked(old('kind') === $kind)> <span><span class="font-medium">{{ __('ad_review.kinds.'.$kind) }}</span><span class="block text-gray-600">{{ __('ad_review.person.kind_help.'.$kind) }}</span></span></label>
        @endforeach
        @error('kind')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <x-form.number name="days" :label="__('ad_review.person.days')" :decimals="0" :help="__('ad_review.person.days_help')" />
    <x-form.textarea name="why" :label="__('ad_review.person.why')" maxlength="400" required />
    <x-form.checkbox name="certain" :label="__('ad_review.person.certain')" />
    <button type="submit" class="btn-secondary !text-red-700">{{ $button }}</button>
</form>
