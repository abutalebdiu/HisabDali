{{-- M13.19 The sum of a sheet: $sheet, $result (ZakatMath), $content, $given. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Support\Paper;

    $rows = [['assets', Money::show($result['assets'])], ['debts', $result['debts'] > 0 ? '− '.Money::show($result['debts']) : Money::show(0)], ['net', Money::show($result['net'])]];
    if ($result['nisab'] !== null) { $rows[] = ['nisab', Money::show($result['nisab'])]; }
    $left = $result['due'] === null ? null : $result['due'] - $given;
@endphp
<section id="result" class="card mb-4 !border-emerald-300" aria-labelledby="result-title">
    <h2 id="result-title" class="font-semibold">{{ __('zakat.result.title') }}</h2>
    <dl class="mt-2 divide-y divide-gray-100 text-sm">
        @foreach ($rows as [$key, $sum])
            <div class="flex items-baseline justify-between gap-3 py-1.5"><dt class="text-gray-600">{{ __('zakat.result.'.$key) }}</dt><dd class="font-medium">{{ $sum }}</dd></div>
        @endforeach
    </dl>
    @if ($result['due'] === null)
        <p class="mt-2 text-sm text-amber-800">{{ __('zakat.result.unknown', ['metal' => __('zakat.metals_of.'.$content['choices']['nisab'])]) }}</p>
    @elseif (! $result['enough'])
        <p class="mt-2 text-lg font-semibold">{{ __('zakat.result.below') }}</p>
        <p class="text-sm text-gray-600">{{ __('zakat.result.below_help') }}@unless ($sheet->isPersonal()) {{ __('zakat.result.below_business') }}@endunless</p>
    @else
        <p class="mt-2 text-sm text-gray-600">{{ __('zakat.result.due') }} ({{ Paper::percent($result['percent']) }})</p>
        <p class="text-2xl font-semibold text-emerald-700">{{ Money::show($result['due']) }}</p>
    @endif
    @if ($given > 0)
        <p class="mt-2 text-sm">{{ __('zakat.result.given') }}: <strong>{{ Money::show($given) }}</strong>
            @if ($left !== null)
                · @if ($left > 0){{ __('zakat.result.left') }}: <strong>{{ Money::show($left) }}</strong>@elseif ($left === 0){{ __('zakat.result.all_given') }}@else{{ __('zakat.result.more', ['amount' => Money::show(-$left)]) }}@endif
            @endif
        </p>
    @endif
</section>
