{{-- M54.06 The own account of the member behind the login, month by month. Needs $member (null: none), $account, $text, $months and the month. Added by hand (batch 33). --}}
@php use App\Modules\MessMoney\Support\Months; $w = fn (string $k) => __('mess_money.mine.'.$k); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    @if ($member === null)<p class="card max-w-2xl">{{ $w('nobody') }}</p>
    @else
        @include('mess_money::partials.months', ['route' => 'panel.mess_money.mine'])
        <section class="card max-w-2xl">@if ($account['closed'])<p class="mb-1 text-sm text-gray-600">{{ $w('done') }}</p>@endif @include('mess_money::partials.account', ['account' => $account, 'whole' => true])</section>
        @if ($months !== [])<p class="mt-4 flex max-w-2xl flex-wrap gap-x-4 gap-y-2 text-sm"><span>{{ $w('done') }}:</span>@foreach ($months as $m)<a class="underline" href="{{ route('panel.mess_money.mine', ['month' => $m]) }}">{{ Months::label($m) }}</a>@endforeach</p>@endif
    @endif
</x-layouts.panel>
