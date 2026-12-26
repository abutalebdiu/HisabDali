{{-- M64.02 Goods and money by site and month. Needs $period, $months, $parties, $party, $formats. Written by hand (batch 38). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); $keep = array_filter(['party' => $party]); @endphp
<x-layouts.panel :title="__('site_credits.report.title')">
    <a href="{{ route('panel.site_credits.index') }}" class="btn-link !px-0">← {{ __('site_credits.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('site_credits.report.title') }}</h1>
    @include('site_credits::partials.period', ['to' => 'panel.site_credits.report'])
    @if (count($parties) > 1)<form method="GET" action="{{ route('panel.site_credits.report') }}" class="mb-3 flex max-w-xl gap-2 print:hidden">@foreach ($days as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<select name="party" class="input" aria-label="{{ __('site_credits.customer') }}"><option value="">{{ __('site_credits.report.all') }}</option>@foreach ($parties as $id => $name)<option value="{{ $id }}" @selected($party === (string) $id)>{{ $name }}</option>@endforeach</select><button type="submit" class="btn-secondary">{{ __('build_goods.show') }}</button></form>@endif
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.site_credits.report', $days + $keep + ['export' => $f])])
    @if ($months['rows'] === [])
        <p class="card text-gray-600">{{ __('site_credits.report.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('site_credits.columns.month') }}</th><th>{{ __('site_credits.site') }}</th><th class="text-right">{{ __('site_credits.columns.goods') }}</th><th class="text-right">{{ __('site_credits.columns.back') }}</th><th class="text-right">{{ __('site_credits.columns.cash') }}</th></tr></thead><tbody>
            @foreach ($months['rows'] as $r)<tr><td class="whitespace-nowrap">{{ Fmt::month($r['month']) }}</td><td><a href="{{ route('panel.site_credits.show', $r['site']->id) }}" class="underline decoration-gray-300">{{ $r['site']->name }}</a><span class="block text-xs text-gray-600">{{ $r['site']->party?->name }}</span></td><td class="text-right">{{ Money::show($r['given']) }}</td><td class="text-right">{{ $r['back'] === 0 ? '—' : Money::show($r['back']) }}</td><td class="text-right">{{ Money::show($r['cash']) }}</td></tr>@endforeach
        </tbody><tfoot><tr class="font-semibold"><td colspan="2">{{ __('site_credits.total') }}</td><td class="text-right">{{ Money::show($months['given']) }}</td><td class="text-right">{{ Money::show($months['back']) }}</td><td class="text-right">{{ Money::show($months['cash']) }}</td></tr></tfoot></table></div>
        <p class="mt-2 text-xs text-gray-600">{{ __('site_credits.report.help') }}</p>
    @endif
</x-layouts.panel>
