{{-- M13.19 The rules and lines of a sheet to read: $sheet, $content. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Support\Lines;
    use App\Modules\Zakat\Support\Paper;
@endphp
<section class="card mb-4 text-sm">
    <h2 class="font-semibold">{{ __('zakat.choices_title') }}</h2>
    <ul class="mt-1">@foreach (Paper::choices($content, $sheet->isPersonal()) as $label => $chosen)<li>{{ $label }}: <span class="font-medium">{{ $chosen }}</span></li>@endforeach</ul>
    @if (! empty($content['prices']))<p class="mt-1">{{ Paper::prices($content) }}</p>@endif
</section>
@foreach (['asset' => 'assets_title', 'debt' => 'debts_title'] as $side => $title)
    @if (($groups = Paper::groups($content, $side, true)) !== [])
        <h2 class="mb-2 mt-4 text-lg font-semibold">{{ __('zakat.'.$title) }}</h2>
        @foreach ($groups as $group => $lines)
            <section class="card mb-3">
                <h3 class="text-sm font-semibold text-gray-700">{{ __('zakat.groups.'.$group) }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($lines as $l)
                        <li class="py-2">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0 break-words">{{ Lines::label($l) }}@unless ($l['used']) <span class="text-xs text-gray-500">({{ __('zakat.not_counted') }})</span>@endunless</span>
                                <span @class(['shrink-0 font-medium', 'text-gray-400' => ! $l['used']])>{{ Money::show((int) $l['paisa']) }}</span>
                            </div>
                            @if (Lines::changed($l))<p class="text-xs text-gray-600">{{ __($sheet->isPersonal() ? 'zakat.found_own' : 'zakat.found', ['amount' => Money::show((int) $l['software'])]) }}@if (filled($l['why'])) · {{ __('zakat.changed_why', ['why' => $l['why']]) }}@endif</p>@endif
                            @if (Lines::note($l) !== '')<p class="text-xs text-gray-500">{{ Lines::note($l) }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
@endforeach
