{{-- M58.05 The pages of milk that is sold. Needs $at (rounds, customers, bills, trades). Added by hand (batch 36). --}}
@php
    use App\Support\Access\Access;
    $links = ['rounds' => ['panel.milk_rounds.index', Access::allows('agri.livestock.milk.deliver')], 'customers' => ['panel.milk_customers.index', Access::allows('agri.livestock.milk.view')], 'bills' => ['panel.milk_bills.index', Access::allows('agri.livestock.milk.view')],
        'trades' => ['panel.livestock_books.trades.index', Access::allows('agri.livestock.money.create') || Access::allows('agri.livestock.profit.view')]];
@endphp
<p class="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-sm print:hidden">
    @foreach ($links as $key => [$route, $may])
        @if ($may && $key === $at)<span class="py-1 font-semibold" aria-current="page">{{ __('milk_rounds.nav.'.$key) }}</span>@elseif ($may)<a class="btn-link !px-0" href="{{ route($route) }}">{{ __('milk_rounds.nav.'.$key) }}</a>@endif
    @endforeach
</p>
