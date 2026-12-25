{{-- M54.03 to M54.06 The pages of the money of a mess. Needs $at. Added by hand (batch 33). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['costs' => Access::allows('home.mess.cost.view') ? 'panel.mess_costs.index' : null, 'money' => Access::allows('home.mess.cost.view') ? 'panel.mess_money.index' : null, 'rate' => Access::allows('home.mess.account.view') ? 'panel.mess_rate.index' : null,
        'months' => Access::allows('home.mess.account.view') ? 'panel.mess_months.index' : null, 'ways' => Access::allows('home.mess.account.manage') ? 'panel.mess_ways.edit' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('mess_money.nav.label') }}">@foreach ($links as $key => $route)<a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-300 text-gray-700' => $key !== $at])>{{ __('mess_money.nav.'.$key) }}</a>@endforeach</nav>
