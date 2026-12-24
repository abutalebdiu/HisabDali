{{-- M48.02 A new subscription. Needs $givers, $party, $words, $from. Added by hand (batch 30). --}}
@php $w = fn (string $k, array $v = []) => __('mosque_donations.subs.'.$k, $v); @endphp
<x-layouts.panel :title="$w('new_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.subscriptions.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('new_title') }}</h1>
    @include('mosque_donations::partials.find', ['action' => route('panel.mosque_donations.subscriptions.create')])
    <form method="POST" action="{{ route('panel.mosque_donations.subscriptions.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">
        @csrf
        @include('mosque_donations::partials.who', ['nameless' => false])
        @include('mosque_donations::partials.rate', ['freq' => 'monthly', 'amount' => null, 'from' => $from, 'fromHelp' => $w('from_help')])
        <x-form.number name="opening" :label="__('mosque_donations.fields.opening')" :help="$w('opening_help')" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('ui.save') }}</button><a href="{{ route('panel.mosque_donations.subscriptions.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
