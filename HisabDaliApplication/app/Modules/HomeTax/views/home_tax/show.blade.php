{{-- M52.06 One income year: the three lists with their sums, tax kept back, and whether it agrees. Needs $year, $sheet, $content, $f (TaxFigures::of), $kept, $manage. Written by hand (batch 32). --}}
@php
    use App\Modules\HomeTax\Support\TaxForm;
    use App\Modules\HomeTax\Support\TaxPaper;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    use Carbon\CarbonImmutable;
    $filled = fn (array $lines) => array_filter($lines, fn ($l) => $l['counted'] !== 0 || ($l['typed'] ?? null) !== null || ($l['heads'] ?? []) !== [] || ($l['items'] ?? []) !== [] || ($l['things'] ?? []) !== []);
@endphp
<x-layouts.panel :title="__('home_tax.back_year', ['year' => TaxForm::name($year)])">
    <a href="{{ route('panel.home_tax.index') }}" class="btn-link !px-0 text-sm">← {{ __('home_tax.back') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('home_tax.back_year', ['year' => TaxForm::name($year)]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ TaxForm::span($year) }}@if ($sheet) · {{ __('home_tax.states.written', ['day' => Display::date($sheet->updated_at->timezone('Asia/Dhaka')), 'name' => (string) $sheet->writer?->name]) }}@endif</p>
    @include('home_tax::partials.about')
    @if ($f['running'])<p class="mb-3 text-sm text-gray-700">{{ __('home_tax.running', ['day' => Display::date(CarbonImmutable::parse($f['until']))]) }}</p>@endif
    @if ($f['ask'] !== 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('home_tax.ask_note', ['amount' => Money::signed($f['ask'])]) }}</p>@endif
    @if ($f['unseen'] > 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('home_tax.unseen', ['count' => Display::number($f['unseen'])]) }}</p>@endif
    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('panel.home_tax.print', $year) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('home_tax.print') }}</a>
        <a href="{{ route('panel.home_tax.print', [$year, 'entries' => 1]) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('home_tax.print_all') }}</a>
        <a href="{{ route('panel.home_tax.excel', $year) }}" class="btn-secondary">{{ __('home_tax.excel') }}</a>
    </div>

    @foreach (['income', 'costs', 'wealth'] as $part)
        <section class="card mb-4">
            <div class="mb-2 flex items-center justify-between gap-3"><h2 class="font-semibold">{{ __('home_tax.parts.'.$part) }}</h2>@if ($manage)<a href="{{ route('panel.home_tax.edit', [$year, $part]) }}" class="btn-secondary !px-3 !py-1.5 text-sm">{{ __('home_tax.arrange') }}</a>@endif</div>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($part === 'wealth' ? $filled($f['assets']) + $filled($f['debts']) : $filled($f[$part]) as $key => $l)
                    @continue($key === TaxForm::LEAVE && $part === 'wealth')
                    <li class="flex justify-between gap-3 py-2"><span class="min-w-0"><span class="break-words">{{ TaxPaper::line($part, $key) }}</span>@if ($part === 'wealth')<br><span class="text-xs text-gray-600 break-words">{{ implode(', ', array_column([...$l['items'], ...$l['things']], 'name')) }}</span>@endif @if (filled($l['words'] ?? null))<br><span class="text-xs text-gray-600">{{ $l['words'] }}</span>@endif</span><span class="shrink-0 tabular-nums">{{ Money::signed($l['counted']) }}</span></li>
                @endforeach
                @if ($part === 'wealth')
                    @foreach (['assets_total', 'debts_total'] as $key)<li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('home_tax.sums.'.$key) }}</span><span class="tabular-nums">{{ Money::signed($f[$key]) }}</span></li>@endforeach
                @else
                    <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __($part === 'income' ? 'home_tax.total_income' : 'home_tax.sums.costs_total') }}</span><span class="tabular-nums">{{ Money::signed($f[$part.'_total']) }}</span></li>
                @endif
            </ul>
        </section>
    @endforeach

    <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('home_tax.check_title') }}</h2>@include('home_tax::partials.check')</section>

    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('home_tax.kept_title') }}</h2>
        @if ($kept === [])
            <p class="mt-1 text-sm text-gray-600">{{ __('home_tax.kept_none') }}</p>
        @else
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($kept as $e)<li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ Display::date(CarbonImmutable::parse($e['day'])) }} · {{ $e['number'] }}@if ($e['words'] !== '')<br><span class="text-xs text-gray-600">{{ $e['words'] }}</span>@endif</span><span class="shrink-0 tabular-nums">{{ Money::signed($e['paisa']) }}</span></li>@endforeach</ul>
            <p class="help">{{ __('home_tax.kept_help') }}</p>
        @endif
    </section>

    @if (filled($content['words']))<section class="card mb-4 text-sm"><h2 class="font-semibold">{{ __('home_tax.fields.note') }}</h2><p class="mt-1 whitespace-pre-line">{{ $content['words'] }}</p></section>@endif
    @if ($manage && $sheet)
        <details class="mb-4 text-sm"><summary class="cursor-pointer text-gray-600">{{ __('home_tax.remove') }}</summary>
            <form method="POST" action="{{ route('panel.home_tax.destroy', $year) }}" class="card mt-2">@csrf @method('DELETE')<p>{{ __('home_tax.remove_help') }}</p><button type="submit" class="btn-secondary mt-2 !text-red-700">{{ __('home_tax.remove_yes') }}</button></form></details>
    @endif
</x-layouts.panel>
