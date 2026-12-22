{{-- M26.05 A person writes a finding. Needs $owners, $me. Added by hand (batch 18). --}}
<x-layouts.admin :title="__('launch_review.findings.new')">
    @include('launch_review::admin._nav', ['active' => 'findings'])
    <h1 class="mb-4 text-xl font-semibold">{{ __('launch_review.findings.new') }}</h1>
    <form method="POST" action="{{ route('admin.launch_review.findings.store') }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf
        <x-form.select name="area" :label="__('launch_review.fields.area')" :options="(array) __('launch_review.areas')" required />
        <x-form.text name="title" :label="__('launch_review.fields.title')" maxlength="200" required />
        <x-form.textarea name="detail" :label="__('launch_review.fields.detail')" maxlength="4000" rows="5" required />
        <x-form.select name="severity" :label="__('launch_review.fields.severity')" value="medium" :options="collect(__('launch_review.severity'))->map(fn ($l, $k) => $l.': '.__('launch_review.severity_help.'.$k))->all()" required />
        <x-form.select name="owner_id" :label="__('launch_review.fields.owner_id')" :value="$me" :options="$owners" required />
        <x-form.date name="due_on" :label="__('launch_review.fields.due_on')" :help="__('launch_review.findings.due_help')" />
        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
    </form>
</x-layouts.admin>
