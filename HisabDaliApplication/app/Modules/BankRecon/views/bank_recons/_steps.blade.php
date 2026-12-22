{{-- M13.16 From the books' balance to the statement's. Needs $figures. --}}
@php use App\Modules\BankRecon\Support\ReconSheet; use App\Modules\Ledger\Support\Money; @endphp
<dl class="text-sm divide-y divide-gray-100">
    @foreach (ReconSheet::steps($figures) as [$key, $paisa])
        <div @class(['flex items-baseline justify-between gap-3 py-1.5', 'font-semibold' => in_array($key, ['books', 'closing'], true), 'text-red-700' => $key === 'plus_off'])>
            <dt>{{ __('bank_recons.sheet.'.$key) }}</dt>
            <dd class="whitespace-nowrap">{{ Money::signed($paisa) }}</dd>
        </div>
    @endforeach
</dl>
