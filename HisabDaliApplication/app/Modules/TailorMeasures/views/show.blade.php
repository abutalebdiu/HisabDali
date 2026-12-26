{{-- M62.02 The measurements of one customer: the last of each person and kind of clothes, older ones folded. Needs $party, $groups, $months. Added by hand (batch 37). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('commerce.tailoring.measure.manage'); @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.tailor_measures.index') }}" class="btn-link !px-0">← {{ __('tailor_measures.title') }}</a>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
        <div class="flex flex-wrap gap-2">@if ($may)<a href="{{ route('panel.tailor_measures.create', $party) }}" class="btn-primary">+ {{ __('tailor_measures.new') }}</a>@endif
            @allowed('commerce.tailoring.order.create')<a href="{{ route('panel.tailor_orders.create', ['party' => $party->getKey()]) }}" class="btn-secondary">{{ __('tailor_measures.to_order') }}</a>@endallowed</div></div>
    <div class="max-w-3xl space-y-4">
        @forelse ($groups as $rows)
            @php $last = $rows->first(); @endphp
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-2"><h2 class="font-semibold">{{ $last->garment?->label() }} · {{ $last->who() }}</h2><p class="text-sm text-gray-600">{{ __('tailor_measures.measured', ['day' => Display::date($last->measured_on)]) }}</p></div>
                @include('tailor_measures::partials.figures', ['set' => $last->figures])
                <div class="mt-3 flex flex-wrap items-center gap-3 text-sm"><a href="{{ route('panel.tailor_measures.slip', $last) }}" class="btn-secondary">{{ __('tailor_measures.slip.button') }}</a>
                    @if ($may)<a href="{{ route('panel.tailor_measures.create', ['party' => $party, 'garment' => $last->garment_id, 'who' => $last->for_whom]) }}" class="btn-link">{{ __('tailor_measures.again') }}</a>
                        <form method="POST" action="{{ route('panel.tailor_measures.drop', $last) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-gray-600">{{ __('tailor_measures.drop') }}</button></form>@endif</div>
                @if ($rows->count() > 1)<details class="mt-3 text-sm"><summary class="cursor-pointer text-emerald-800">{{ __('tailor_measures.older', ['n' => Display::number($rows->count() - 1)]) }}</summary>
                    @foreach ($rows->slice(1) as $old)<div class="mt-3 border-t border-gray-100 pt-2"><p class="text-gray-600">{{ __('tailor_measures.measured', ['day' => Display::date($old->measured_on)]) }}</p>@include('tailor_measures::partials.figures', ['set' => $old->figures])</div>@endforeach</details>@endif
            </section>
        @empty
            <p class="card text-gray-600">{{ __('tailor_measures.none_of') }}</p>
        @endforelse
        @if ($may && $groups->isNotEmpty())
            <details class="card text-sm"><summary class="cursor-pointer font-medium">{{ __('tailor_measures.erase.title') }}</summary><p class="mt-2 text-gray-700">{{ __('tailor_measures.erase.help', ['n' => Display::number($months)]) }}</p>
                <form method="POST" action="{{ route('panel.tailor_measures.erase', $party) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('tailor_measures.erase.button') }}</button></form></details>
        @endif
    </div>
</x-layouts.panel>
