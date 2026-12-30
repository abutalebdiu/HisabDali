{{-- M60.05, M61.05 The usual papers of a shop, mill or cold storage, each with what is known of it. Adding, renewing and the reminders are the common pages of papers.
     Needs $business, $rows, $not (App\Modules\Licences\Support\LicenceList::rows), $online (null but for a pharmacy), $nav. Written by hand (batch 37). --}}
@php
    use App\Support\Display; use Carbon\CarbonImmutable;
    $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));
    $add = fn (string $kind) => route('panel.documents.create', ['owner' => 'business:'.$business->id, 'kind' => $kind, 'back' => route('panel.licences.index', [], false)]);
@endphp
<x-layouts.panel :title="__('licences.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('licences.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('licences.intro') }}</p>
    @includeIf($nav.'::partials.nav', ['at' => 'licences'])
    <ul class="grid gap-3 lg:grid-cols-2">
        @foreach ($rows as $row)
            @php $paper = $row['paper']; @endphp
            <li class="card space-y-2 text-sm">
                <p class="flex items-start justify-between gap-3"><span class="text-base font-semibold">{{ $row['label'] }}</span>
                    <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-700' => $row['state'] === 'ok', 'bg-amber-50 text-amber-800' => in_array($row['state'], ['soon', 'no_date', 'missing'], true), 'bg-rose-50 text-rose-700' => $row['state'] === 'ended'])>{{ __('licences.states.'.$row['state']) }}</span></p>
                @if ($paper)
                    <div class="flex items-start gap-3">
                        @if ($paper->isImage())<a href="{{ route('panel.documents.show', $paper) }}" class="shrink-0"><img src="{{ route('panel.documents.file', $paper) }}" alt="{{ $row['label'] }}" class="h-20 w-20 rounded-xl border border-gray-200 object-cover" loading="lazy"></a>@endif
                        <div class="min-w-0 space-y-0.5">
                            <p>{{ __('licences.number') }}: <span class="font-medium">{{ $paper->number ?: '—' }}</span></p>
                            @if ($row['left'] !== null)<p>{{ __('licences.until') }}: <span class="font-medium">{{ $day($paper->expires_on->toDateString()) }}</span> · {{ __('licences.'.($row['left'] < 0 ? 'over' : ($row['left'] === 0 ? 'today' : 'left')), ['n' => Display::number(abs($row['left']))]) }}</p>@else<p class="text-gray-600">{{ __('licences.no_date') }}</p>@endif
                            @if ($row['renew_from'])<p class="text-gray-700">{{ __('licences.renew_from', ['day' => $day($row['renew_from'])]) }}</p>@endif
                            @if ($row['renew_by'])<p class="text-gray-700">{{ __('licences.renew_by', ['day' => $day($row['renew_by'])]) }}</p>@endif
                            <a href="{{ route('panel.documents.show', $paper) }}" class="btn-link !px-0 !py-0">{{ __('licences.open') }}</a>
                        </div>
                    </div>
                @endif
                @foreach ($row['law'] as $part)<p class="text-gray-600">{{ __('licences.law.'.$row['kind'].'.'.$part) }}</p>@endforeach
                @if ($row['law'] !== [])<p class="text-xs text-gray-600">{{ __('licences.'.($row['law'] === ['kiln'] ? 'confirm_kiln' : (array_intersect($row['law'], ['hatchery', 'fish_farm']) !== [] ? 'confirm_fish' : 'confirm'))) }}</p>@endif
                <div class="flex flex-wrap items-center gap-2">
                    @allowed('core.document.document.create')
                        @if ($row['renew'])<a href="{{ route('panel.documents.renew', $paper) }}" @class([$row['state'] === 'ok' ? 'btn-secondary' : 'btn-primary'])>{{ __('licences.renew') }}</a>
                        @elseif ($paper === null)<a href="{{ $add($row['kind']) }}" class="btn-primary">{{ __('licences.add') }}</a>@endif
                    @endallowed
                    @if ($paper === null)
                        @allowed('core.document.document.update')<form method="POST" action="{{ route('panel.licences.need', $row['kind']) }}">@csrf @method('PUT')<input type="hidden" name="needed" value="0"><button type="submit" class="btn-link">{{ __('licences.not_needed') }}</button></form>@endallowed
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    @if ($not->isNotEmpty())
        <details class="card mt-4 text-sm"><summary class="cursor-pointer font-medium">{{ __('licences.away') }} ({{ Display::number($not->count()) }})</summary>
            <ul class="mt-2 divide-y divide-gray-100">@foreach ($not as $row)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ $row['label'] }}</span>
                @allowed('core.document.document.update')<form method="POST" action="{{ route('panel.licences.need', $row['kind']) }}">@csrf @method('PUT')<input type="hidden" name="needed" value="1"><button type="submit" class="btn-link">{{ __('licences.need_it') }}</button></form>@endallowed</li>@endforeach</ul>
        </details>
    @endif
    @if ($online)
        {{-- Batch 46 (M83.05) --}}
        <section class="card mt-4 space-y-2 text-sm"><h2 class="text-base font-semibold">{{ __('licences.online.'.($online['open'] ? 'open' : 'shut')) }}</h2>
            <p class="text-gray-700">{{ __('licences.online.why') }}</p>
            <ul class="space-y-1">@foreach (['legal', 'licence'] as $what)<li class="flex gap-2"><span aria-hidden="true">{{ $online[$what] ? '✓' : '○' }}</span><span>{{ __('licences.online.'.$what.'.'.($online[$what] ? 'yes' : 'no')) }}</span></li>@endforeach</ul>
            <p class="text-gray-600">{{ __('licences.online.name') }}</p>
            @if (Route::has('panel.seller_licences.index') && \App\Modules\Reports\Support\ModuleSwitch::on($business, 'M15'))@allowed('commerce.seller.licence.view')<a href="{{ route('panel.seller_licences.index') }}" class="btn-link !px-0">{{ __('licences.online.send') }}</a>@endallowed @endif</section>
    @endif
    <p class="mt-4 text-sm text-gray-600">{{ __('licences.reminders') }} <a href="{{ route('panel.documents.expiry') }}" class="btn-link !p-0">{{ __('licences.all_papers') }}</a></p>
</x-layouts.panel>
