{{-- M30.02 Every animal, batch and pond with cost, sales and what is left (/panel/livestock_books). Needs $rows (Books::rows), $sum, $still, $hidden, $finished, $period, $query, $formats, $mayTrade. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $cols = ['bought', 'feed', 'care', 'other', 'cost', 'sold', 'produce', 'income', 'left']; $url = route('panel.livestock_books.index');
    $count = fn ($r) => $r->heads === null ? '' : __($r->heads->estimated ? 'livestock_books.about' : 'livestock_books.alive', ['n' => Display::number($r->heads->alive)]);
    $open = fn ($r) => $r->key === '' ? null : route('panel.livestock_books.one', ['key' => $r->key] + ($period?->query() ?? []));
@endphp
<x-layouts.panel :title="__('livestock_books.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('livestock_books.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('livestock_books.intro') }}</p>
    @include('livestock_books::partials.nav', ['at' => 'books'])
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @if ($mayTrade && $rows->isNotEmpty())<div class="mb-4 flex flex-wrap gap-2"><a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'sale']) }}" class="btn-primary">{{ __('livestock_books.new.sale') }}</a><a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy']) }}" class="btn-secondary">{{ __('livestock_books.new.buy') }}</a></div>@endif

    @if ($rows->isEmpty() && $hidden === 0 && $period === null)
        <div class="card"><p class="text-gray-600">{{ __('livestock_books.none') }}</p>@if (Route::has('panel.livestock.index'))@allowed('agri.livestock.unit.view')<a href="{{ route('panel.livestock.index') }}" class="btn-primary mt-3">{{ __('livestock_books.add_unit') }}</a>@endallowed @endif</div>
    @else
        @include('livestock_books::partials.period', ['url' => $url, 'keep' => $finished ? ['all' => 1] : []])
        @include('livestock_books::partials.money')

        <ul class="space-y-2 lg:hidden">
            @foreach ($rows as $r)
                <li class="card !p-3 text-sm">
                    <a @if ($open($r)) href="{{ $open($r) }}" @endif class="flex items-start justify-between gap-3">
                        <span class="min-w-0"><span class="font-medium">{{ $r->label }}</span><span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$r->sub, $count($r)])) }}</span></span>
                        <span class="shrink-0 text-right"><span class="block text-xs text-gray-500">{{ __($r->money['left'] >= 0 ? 'livestock_books.columns.left' : ((int) $r->heads?->alive > 0 ? 'livestock_books.spent_so_far' : 'livestock_books.short_by')) }}</span><span class="font-semibold">{{ Money::show(abs($r->money['left'])) }}</span></span>
                    </a>
                    <p class="mt-1 text-xs text-gray-600">{{ __('livestock_books.columns.cost') }} {{ Money::signed($r->money['cost']) }} · {{ __('livestock_books.columns.income') }} {{ Money::signed($r->money['income']) }}</p>
                </li>
            @endforeach
        </ul>
        <div class="card hidden overflow-x-auto p-0 text-sm lg:block">
            <table class="w-full">
                <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('livestock_books.columns.name') }}</th>@foreach ($cols as $c)<th class="px-3 py-2 text-right font-medium">{{ __('livestock_books.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($rows as $r)
                        <tr><td class="px-3 py-2">@if ($open($r))<a href="{{ $open($r) }}" class="font-medium hover:underline">{{ $r->label }}</a>@else<span class="font-medium">{{ $r->label }}</span>@endif<span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$r->sub, $count($r)])) }}</span></td>
                            @foreach ($cols as $c)<td @class(['whitespace-nowrap px-3 py-2 text-right', 'font-semibold' => in_array($c, ['cost', 'income', 'left'], true)])>{{ $r->money[$c] === 0 ? '' : Money::signed($r->money[$c]) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
                @if ($rows->count() > 1)<tfoot><tr class="border-t border-gray-200 font-semibold"><td class="px-3 py-2">{{ __('livestock_books.all') }}</td>@foreach ($cols as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ Money::signed($sum[$c]) }}</td>@endforeach</tr></tfoot>@endif
            </table>
        </div>
        @if ($hidden > 0)<p class="my-3 text-sm"><a href="{{ route('panel.livestock_books.index', ['all' => 1]) }}" class="btn-link !px-0">{{ __('livestock_books.show_all') }}</a></p>@endif
        <div class="my-3 space-y-1 text-xs text-gray-500"><p>{{ __('livestock_books.income_note') }}</p><p>{{ __('livestock_books.own_work') }}</p></div>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.livestock_books.index', $query + ['export' => $f])])
    @endif
</x-layouts.panel>
