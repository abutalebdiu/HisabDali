{{-- M26.05 Settings of the review. Needs $settings. Added by hand (batch 18). --}}
<x-layouts.admin :title="__('launch_review.settings.title')">
    @include('launch_review::admin._nav', ['active' => 'settings'])
    <h1 class="mb-4 text-xl font-semibold">{{ __('launch_review.settings.title') }}</h1>
    <form method="POST" action="{{ route('admin.launch_review.settings.save') }}" class="card max-w-xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <p class="text-sm text-gray-600">{{ __('launch_review.settings.help') }}</p>
        @foreach ($settings as $key => $value)
            <x-form.number :name="$key" :label="__('launch_review.fields.'.$key)" :value="$value" :decimals="0" required />
        @endforeach
        @allowed('admin.launch_review.sign')
        <x-form.text name="reason" :label="__('launch_review.fields.reason')" maxlength="300" required />
        @include('launch_review::admin._code', ['id' => 'settings_code'])
        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
        @endallowed
    </form>
</x-layouts.admin>
