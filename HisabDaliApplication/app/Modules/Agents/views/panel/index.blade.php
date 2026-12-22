{{-- M19.07 The seller's money with agents and the fees to pay (/panel/agent_money). Needs $agents, $settlements, $setOff. Added by hand (batch 17). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('commerce.seller.remit.confirm');
@endphp
<x-layouts.panel :title="__('agent_money.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('agent_money.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('agent_money.intro') }}</p>

    @forelse ($agents as $a)
        @php $rows = $a->rows; $open = $rows->where('waiting', false); @endphp
        <section class="card mb-3 flex flex-wrap items-center gap-3 text-sm">
            <div class="min-w-0 flex-1">
                <p class="font-medium">{{ $a->agent->carrierName() }} @if ($a->agent->user?->mobile)<a href="tel:{{ $a->agent->user->mobile }}" class="btn-link">{{ __('seller_order.call') }}</a>@endif</p>
                @if ($rows->isNotEmpty())<p class="text-gray-600">{{ __('agent_money.panel.held') }}: <span class="font-semibold text-gray-900">{{ Money::show((int) $rows->sum('left')) }}</span> · {{ __('agent_money.orders', ['count' => Display::number($rows->count())]) }} · {{ __('agent_money.panel.oldest', ['day' => Display::digits($rows->min('since')->timezone('Asia/Dhaka')->format('d-m-Y'))]) }}@if ($rows->contains('late', true)) <span class="text-rose-700">({{ __('agent_money.late') }})</span>@endif</p>@endif
                @if ($a->fees > 0)<p class="text-gray-600">{{ __('agent_money.panel.due') }}: <span class="font-semibold text-gray-900">{{ Money::show($a->fees) }}</span></p>@endif
            </div>
            @if ($may && $open->isNotEmpty())<a href="{{ route('panel.agent_money.receive', $a->agent) }}" class="btn-primary">{{ __('agent_money.panel.receive') }}</a>@endif
            @if ($may && $a->fees > 0)<a href="{{ route('panel.agent_money.fees', $a->agent) }}" class="btn-secondary">{{ __('agent_money.panel.pay') }}</a>@endif
        </section>
    @empty
        <p class="card mb-3 text-gray-600">{{ __('agent_money.panel.nobody') }}</p>
    @endforelse

    @if ($may)
        <form method="POST" action="{{ route('panel.agent_money.set_off') }}" class="card mb-4 max-w-3xl">
            @csrf
            @method('PUT')
            <x-form.checkbox name="set_off" :label="__('agent_money.panel.set_off')" :checked="$setOff" :help="__('agent_money.panel.set_off_help')" />
            <button type="submit" class="btn-secondary mt-3">{{ __('agent_money.panel.save') }}</button>
        </form>
    @endif

    @if ($settlements->isNotEmpty())
        <h2 class="mb-2 font-semibold">{{ __('agent_money.panel.list') }}</h2>
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('agent_money.number') }}</th><th>{{ __('agent_money.who') }}</th><th></th><th class="text-right">{{ __('agent_money.amount') }}</th><th>{{ __('agent_money.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($settlements as $row)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('panel.agent_money.show', $row) }}" class="btn-link !px-0">{{ $row->number }}</a><span class="block text-xs text-gray-500">{{ Display::date($row->paid_on) }}</span></td>
                            <td>{{ $row->agent?->carrierName() }}</td><td>{{ __('agent_money.kinds.'.$row->kind) }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($row->said_paisa) }}</td>
                            <td @class(['font-medium text-amber-800' => $row->isWaiting()])>{{ $row->stateLabel() }}@if ($row->shortPaisa() > 0)<span class="block text-xs text-rose-700">{{ __('agent_money.less', ['amount' => Money::show($row->shortPaisa())]) }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $settlements->links() }}</div>
    @endif
</x-layouts.panel>
