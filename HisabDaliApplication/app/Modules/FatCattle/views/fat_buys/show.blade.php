{{-- M59.01 One purchase: its animals with what each cost, the sums, taking it back. Needs $buy, $sums, $trades, $weights, $busy, $mayUndo. Added by hand (batch 36). --}}
@php use App\Modules\FatCattle\Support\FatList; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\Units; use App\Support\Access\Access; use App\Support\Display; $undone = $buy->undone_at !== null; @endphp
<x-layouts.panel :title="__('fat_buys.one')">
    <a href="{{ route('panel.fat_buys.index') }}" class="btn-link !px-0">← {{ __('fat_buys.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('fat_buys.one') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($buy->done_on), FatList::place($buy), $buy->party?->name])) }}</p>
    @if ($undone)<p class="card mb-4 max-w-3xl text-sm text-red-700" role="status">{{ __('fat_buys.undone_why', ['day' => Display::date($buy->undone_at->setTimezone('Asia/Dhaka')), 'reason' => $buy->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-3xl !p-0" aria-label="{{ __('fat_buys.parts.animals') }}"><ul class="divide-y divide-gray-100">
        @foreach ($buy->animals->sortBy(fn ($a) => $a->unitRow->asset->code) as $a)
            @php $t = $trades[$a->livestock_unit_id] ?? null; $u = $a->unitRow; $more = $t ? $t->toll_paisa + $t->broker_paisa + $t->transport_paisa : 0; @endphp
            <li class="flex items-start justify-between gap-3 px-4 py-3"><span class="min-w-0"><a class="font-medium text-emerald-800 hover:underline" href="{{ route('panel.fat_cattle.show', $u) }}">{{ $u->asset->name }}</a>
                <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$u->kindName(), $a->bought_kg ? __('fat_weights.kg', ['n' => Display::quantity($a->bought_kg)]).' ('.__('fat_weights.hows.'.$a->bought_how).')' : null, $t && $a->bought_kg ? __('fat_buys.per_kg', ['price' => Money::show((int) round($t->total_paisa / $a->bought_kg))]) : null])) }}</span></span>
                <span class="shrink-0 text-right">@if ($t)<a class="font-semibold hover:underline" href="{{ route('panel.livestock_books.trades.show', $t) }}">{{ Money::show($t->total_paisa) }}</a>@if ($more > 0)<span class="block text-sm text-gray-600">+ {{ Money::show($more) }} = {{ Money::show($t->total_paisa + $more) }}</span>@endif
                    @elseif (! $undone)<span class="text-sm text-gray-600">{{ __('fat_buys.no_price') }}</span>@if ($u->asset->isActive() && Access::allows('agri.livestock.money.create'))<a class="block text-sm underline" href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy', 'of' => Units::key($u)]) }}">{{ __('dairy_cows.show.price_write') }}</a>@endif @endif</span></li>
        @endforeach
    </ul></section>
    @if (! $undone)
        <dl class="card mb-4 max-w-3xl divide-y divide-gray-100 text-sm">@foreach (array_filter(['price' => $sums['price'], 'toll' => $sums['toll'], 'broker' => $sums['broker'], 'transport' => $sums['transport'], 'total' => $sums['total'], 'due' => $sums['due']]) as $k => $v)<div @class(['flex justify-between gap-3 py-2', 'font-semibold' => $k === 'total', 'text-amber-800' => $k === 'due'])><dt>{{ __('fat_buys.sums.'.$k) }}</dt><dd>{{ Money::show($v) }}</dd></div>@endforeach</dl>
        @if ($sums['total'] > $sums['price'])<p class="help mb-4 max-w-3xl">{{ __('fat_buys.shared_by.'.$buy->shared) }}</p>@endif
    @endif
    @if ($buy->note)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ $buy->note }}</p>@endif
    @if ($mayUndo)
        <details class="card max-w-3xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('fat_buys.undo') }}</summary>
            @if ($busy->isNotEmpty())<p class="mt-2 text-sm text-gray-700">{{ __('fat_cattle.errors.busy', ['names' => $busy->map(fn ($u) => $u->asset->name)->implode(', ')]) }}</p>@endif
            <form method="POST" action="{{ route('panel.fat_buys.undo', $buy) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('dairy_cows.fields.reason')" required maxlength="200" :help="__('fat_buys.help.undo')" /><button type="submit" class="btn-danger">{{ __('fat_buys.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
