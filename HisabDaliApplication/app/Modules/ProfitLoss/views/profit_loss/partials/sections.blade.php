{{--
    M13.06 The accounts view (FR-M13.06-05): five sections with their accounts
    and totals; an account opens its statement for the period to holders of
    core.ledger.account.view (FR-M13.06-07). Variables: $sections, $period.
    Added by hand.
--}}
@php use App\Support\Display; use App\Modules\Stock\Support\Num; @endphp
<div class="card !p-0 mb-4">
    @foreach ($sections as $key => $section)
        <div class="border-b border-gray-100 last:border-0">
            <div class="flex items-center justify-between gap-2 px-4 pt-3 pb-1">
                <h3 class="font-semibold text-sm">{{ __('profit_loss.sections.'.$key) }}</h3>
                <span @class(['text-sm font-semibold', 'text-red-700' => $section['total'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($section['total'])) }}</span>
            </div>
            @if ($key === 'moved_to_stock' && $section['lines'] !== [])
                <p class="px-4 text-xs text-gray-500">{{ __('profit_loss.msg.cost_moved_help') }}</p>
            @endif
            <ul class="pb-2">
                @foreach ($section['lines'] as $line)
                    <li class="flex items-center justify-between gap-2 px-4 py-1 text-sm">
                        @allowed('core.ledger.account.view')
                        <a href="{{ route('panel.accounts.show', [$line['account_id'], 'from' => $period['from'], 'to' => $period['to']]) }}" class="text-gray-700 hover:underline min-w-0 truncate">{{ $line['code'] }} · {{ $line['name'] }}</a>
                        @else
                        <span class="text-gray-700 min-w-0 truncate">{{ $line['code'] }} · {{ $line['name'] }}</span>
                        @endallowed
                        <span @class(['shrink-0', 'text-red-700' => $line['amount'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($line['amount'])) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
