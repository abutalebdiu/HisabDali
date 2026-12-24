{{-- M52.05 What there was at the start, all accounts on one form. Needs $open (accounts without a start). Added by hand (batch 32). --}}
@php $w = fn (string $k, array $v = []) => __('home_accounts.start.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <form method="POST" action="{{ route('panel.home_accounts.start.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        @error('sums')<p class="error" role="alert">{{ $message }}</p>@enderror
        @foreach ($open as $a)<x-form.number name="sums[{{ $a->getKey() }}]" :label="$a->label()" />@endforeach
        <x-form.date name="day" :label="__('home_accounts.fields.day')" :value="now('Asia/Dhaka')->toDateString()" :help="$w('help')" required />
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.home_accounts.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
