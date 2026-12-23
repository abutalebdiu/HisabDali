{{-- M38 Links between the pages of the daily deposit. Needs $at (key of the page). Added by hand (batch 21). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'list' => Access::allows('transport.collection.deposit.view') ? 'panel.daily_deposits.index' : null,
        'arrears' => Access::allows('transport.collection.deposit.view') ? 'panel.daily_arrears.index' : null,
        'ledger' => Access::allows('transport.collection.deposit.view') ? 'panel.driver_ledger.index' : null,
        'targets' => Access::allows('transport.collection.target.view') ? 'panel.daily_targets.index' : null,
        'backdated' => Access::allows('transport.collection.backdated.view') ? 'panel.daily_backdated.index' : null,
        'settings' => Access::allows('core.business.settings.update') ? 'panel.daily_deposits.settings' : null,
    ]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('daily_deposits.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('daily_deposits.nav.'.$key) }}</a>
    @endforeach
</nav>
