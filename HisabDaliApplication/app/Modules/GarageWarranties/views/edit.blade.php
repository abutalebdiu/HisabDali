{{-- M84.05 The warranties of one bill, changed or written later. Needs $bill, $job. Added by hand (batch 47). --}}
<x-layouts.panel :title="__('garage_warranties.edit.title', ['n' => $job->number()])">
    <a href="{{ route('panel.garage_warranties.index') }}" class="btn-link !px-0 text-sm">← {{ __('garage_warranties.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('garage_warranties.edit.title', ['n' => $job->number()]) }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $job->vehicle->label() }}. {{ __('garage_warranties.edit.help') }}</p>
    <form method="POST" action="{{ route('panel.garage_warranties.update', $bill) }}" class="max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        @include('garage_warranties::partials.bill', ['job' => $job])
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
