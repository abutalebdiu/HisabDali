{{-- M68.05 All hires of one customer. Needs $party, $hires, $money, $due, $over, $deposit. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $row = 'flex justify-between gap-3'; @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.gear_hires.index') }}" class="btn-link !px-0">← {{ __('gear_hires.title') }}</a>
    <div class="mb-3 flex max-w-3xl flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>@if (Access::allows('service.events.hire.record'))<a href="{{ route('panel.gear_hires.create', ['party' => $party->getKey()]) }}" class="btn-secondary">{{ __('gear_hires.new') }}</a>@endif</div>
    <section class="card mb-4 max-w-3xl"><dl class="space-y-1"><div class="{{ $row }} font-semibold"><dt>{{ __('gear_hires.party.due') }}</dt><dd>{{ Money::show($due) }}</dd></div>@if ($over > 0)<div class="{{ $row }}"><dt>{{ __('gear_hires.party.over') }}</dt><dd>{{ Money::show($over) }}</dd></div>@endif<div class="{{ $row }}"><dt>{{ __('gear_hires.party.deposit') }}</dt><dd>{{ Money::show($deposit) }}</dd></div></dl>
        <p class="help">{{ __('gear_hires.party.help') }}</p>@if (Access::allows('core.party.party.view'))<a href="{{ route('panel.parties.show', $party->getKey()) }}" class="btn-link !px-0">{{ __('gear_hires.party.all') }}</a>@endif</section>
    <section class="card max-w-3xl !p-0">@if ($hires->isEmpty())<p class="p-4 text-gray-600">{{ __('gear_hires.list.none') }}</p>@else<ul class="divide-y divide-gray-100">@foreach ($hires as $hire) @include('gear_hires::partials.row', ['m' => $money[$hire->id]]) @endforeach</ul>@endif</section>
</x-layouts.panel>
