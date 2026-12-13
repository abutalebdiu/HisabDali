{{--
    M05.03 Rent terms of a leased plot, or "নবায়ন" when $renew: new lease
    dates and timing, then the rent. next_due_on must be one of the period
    dates (MSG-M05.03-03); the page lists them when known. Added by hand.
--}}
@php
    use App\Support\Display;
    use App\Modules\Farm\Support\LeaseTerms;
    use Carbon\CarbonImmutable;
@endphp

<x-layouts.panel :title="$renew ? __('plots.lease.renew') : __('plots.lease.title')">
    <a href="{{ route('panel.plots.show', $plot) }}" class="btn-link !px-0">← {{ $plot->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ $renew ? __('plots.lease.renew') : __('plots.lease.title') }}: {{ $plot->name }}</h1>
    <p class="text-sm text-gray-600">{{ $plot->ownerParty?->name }}</p>

    <form method="POST" action="{{ $renew ? route('panel.plots.lease.renew', $plot) : route('panel.plots.lease.update', $plot) }}" class="mt-4 grid gap-4 lg:grid-cols-3">
        @csrf
        @unless ($renew) @method('PUT') @endunless
        <div class="lg:col-span-2 space-y-4">
            @if ($renew)
                <section class="card">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.date name="lease_from" :label="__('plots.lease.fields.lease_from')" :value="$values['lease_from']" required />
                        <x-form.date name="lease_to" :label="__('plots.lease.fields.lease_to')" :value="$values['lease_to']" />
                        <x-form.select name="rent_timing" :label="__('plots.lease.fields.rent_timing')" :options="collect(LeaseTerms::TIMINGS)->mapWithKeys(fn ($t) => [$t => __('plots.lease.timings.'.$t)])->all()" :value="$values['rent_timing']" required />
                    </div>
                </section>
            @endif
            <section class="card">
                <h2 class="font-semibold mb-3">{{ __('plots.lease.section_rent') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.number name="rent_amount" :label="__('plots.lease.fields.rent_amount')" :value="$values['rent_amount']" :decimals="2" required />
                    <x-form.select name="rent_freq" :label="__('plots.lease.fields.rent_freq')" :options="collect(LeaseTerms::FREQS)->mapWithKeys(fn ($f) => [$f => __('plots.lease.freqs.'.$f)])->all()" :value="$values['rent_freq']" required />
                    <x-form.date name="next_due_on" :label="__('plots.lease.fields.next_due_on')" :value="$values['next_due_on']" required :help="__('plots.lease.help.next_due_on')" />
                    <x-form.number name="remind_before_days" :label="__('plots.lease.fields.remind_before_days')" :value="$values['remind_before_days']" :decimals="0" required />
                </div>
                @if ($dates !== [])
                    <p class="help">{{ __('plots.lease.period_dates', ['dates' => collect(array_slice($dates, 0, 6))->map(fn ($d) => Display::date(CarbonImmutable::parse($d)))->implode(', ')]) }}</p>
                @endif
            </section>
        </div>
        <aside class="space-y-3">
            <section class="card text-sm text-gray-600"><p>{{ __('plots.lease.not_in_books') }}</p></section>
            <button type="submit" class="btn-primary w-full justify-center">{{ __('plots.save') }}</button>
        </aside>
    </form>
</x-layouts.panel>
