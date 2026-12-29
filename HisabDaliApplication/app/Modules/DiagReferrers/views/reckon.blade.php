{{-- M77.03 A look before a reckoning is written: bill by bill, no patient and no test. Needs $diagReferrer, $until, $today, $all, $formKey. Added by hand (batch 45). --}}
@php use App\Modules\ChamberPatients\Support\ChamberSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('diag_referrers.reckon.title')">
    <a href="{{ route('panel.diag_referrers.show', $diagReferrer) }}" class="btn-link !px-0">← {{ $diagReferrer->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('diag_referrers.reckon.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('diag_referrers.reckon.help') }}</p>
    <form method="GET" action="{{ route('panel.diag_referrers.look', $diagReferrer) }}" class="mb-4 flex flex-wrap items-end gap-3" novalidate><x-form.date name="until" :label="__('diag_referrers.fields.until')" :value="$until" :max="$today" /><button type="submit" class="btn-secondary">{{ __('diag_referrers.reckon.look') }}</button></form>
    <div class="max-w-3xl space-y-3">
        @if ($all['no_rate'] > 0)<p class="card !py-3 text-sm text-amber-900">{{ __('diag_referrers.reckon.no_rate', ['n' => Display::number($all['no_rate'])]) }} <a href="{{ route('panel.diag_referrers.rates') }}" class="btn-link !px-0 !py-0">{{ __('diag_referrers.rates.title') }}</a></p>@endif
        @if ($all['shut'] > 0)<p class="card !py-3 text-sm text-gray-700">{{ __('diag_referrers.reckon.while_shut', ['n' => Display::number($all['shut'])]) }}</p>@endif
        @if ($all['waiting'] > 0)<p class="card !py-3 text-sm text-gray-700">{{ __('diag_referrers.reckon.waiting', ['n' => Display::number($all['waiting'])]) }}</p>@endif
        @if ($all['rows'] === [])<p class="card text-gray-600">{{ __('diag_referrers.reckon.nothing') }}</p>
        @else
            @include('diag_referrers::partials.rows', ['rows' => array_map(fn ($r) => ['label' => __('diag_bills.number', ['n' => ChamberSettings::num($r['number'])]), 'day' => \Carbon\CarbonImmutable::parse($r['day'])] + $r, $all['rows']), 'total' => $all['total']])
            @if ($all['total'] <= 0)<p class="card text-sm text-gray-700">{{ __('diag_referrers.errors.below', ['sum' => Money::show(-$all['total'])]) }}</p>
            @else<form method="POST" action="{{ route('panel.diag_referrers.reckon', $diagReferrer) }}" class="space-y-2" novalidate>@csrf<input type="hidden" name="until" value="{{ $until }}"><input type="hidden" name="seen" value="{{ $all['total'] }}"><input type="hidden" name="form_key" value="{{ $formKey }}">
                @foreach (['until', 'seen', 'form'] as $k)@error($k)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                <button type="submit" class="btn-primary !py-3">{{ __('diag_referrers.reckon.write', ['sum' => Money::show($all['total'])]) }}</button></form>@endif
        @endif
    </div>
</x-layouts.panel>
