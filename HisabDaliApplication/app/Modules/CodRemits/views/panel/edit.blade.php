{{-- M18.07 A draft: what came for each order, the charges and the sum, then confirm. Needs $remit, $sums, $accounts, $categories, $problems, $more. Added by hand (batch 16). --}}
@php
    use App\Modules\CodRemits\Models\CodRemitLine; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $wrong = collect($problems)->whereNotNull('line')->keyBy('line');
@endphp
<x-layouts.panel :title="$remit->number">
    <a href="{{ route('panel.cod_remits.index', ['tab' => 'remits']) }}" class="btn-link !px-0">← {{ __('cod_remit.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl">{{ $remit->holderText() }} <span class="font-mono text-base text-gray-500">{{ $remit->number }}</span> @include('cod_remits::panel._state')</h1>

    <form method="POST" action="{{ route('panel.cod_remits.update', $remit) }}" class="space-y-4" novalidate>
        @csrf
        @method('PUT')
        <section class="card grid gap-3 sm:grid-cols-3">
            <x-form.date name="remitted_on" :label="__('cod_remit.fields.remitted_on')" :value="$remit->remitted_on->toDateString()" required />
            <x-form.select name="account_id" :label="__('cod_remit.fields.account_id')" :value="$remit->account_id" :options="$accounts" required />
            <x-form.text name="reference" :label="__('cod_remit.fields.reference')" :value="$remit->reference" maxlength="60" />
        </section>

        <section class="card overflow-x-auto p-0">
            <h2 class="px-4 pt-4 font-semibold">{{ __('cod_remit.lines') }}</h2>
            <p class="px-4 text-sm text-gray-600">{{ __('cod_remit.lines_help') }}</p>
            <table class="table mt-2">
                <thead><tr><th>{{ __('cod_remit.order') }}</th><th class="text-right">{{ __('cod_remit.sums.expected') }}</th><th>{{ __('cod_remit.fields.handed') }}</th><th>{{ __('cod_remit.fields.charge') }}</th><th>{{ __('cod_remit.if_not_same') }}</th><th>{{ __('cod_remit.drop') }}</th></tr></thead>
                <tbody>
                    @foreach ($remit->lines as $line)
                        <tr @class(['align-top', 'bg-amber-50' => isset($wrong[(string) $line->id])])>
                            <td class="whitespace-nowrap"><a href="{{ route('panel.seller_orders.show', $line->seller_order_id) }}" class="btn-link !px-0 font-mono">{{ $line->order?->number }}</a><span class="block text-xs text-gray-500">{{ $line->order?->buyer_name }}@if ($line->order?->tracking_no) · {{ $line->order->tracking_no }}@endif</span></td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($line->expected_paisa) }}</td>
                            <td class="min-w-28"><x-form.number :name="'lines['.$line->id.'][handed]'" :value="Money::toTaka($line->handed_paisa)" :aria-label="__('cod_remit.fields.handed')" /></td>
                            <td class="min-w-24"><x-form.number :name="'lines['.$line->id.'][charge]'" :value="$line->charge_paisa > 0 ? Money::toTaka($line->charge_paisa) : null" :aria-label="__('cod_remit.fields.charge')" /></td>
                            <td class="min-w-44 space-y-1"><x-form.select :name="'lines['.$line->id.'][reason]'" :value="$line->reason" :options="__('cod_remit.reasons')" :aria-label="__('cod_remit.fields.reason')" /><x-form.text :name="'lines['.$line->id.'][note]'" :value="$line->note" maxlength="200" :placeholder="__('cod_remit.fields.line_note')" :aria-label="__('cod_remit.fields.line_note')" />
                                @isset($wrong[(string) $line->id])<p class="text-xs text-rose-700">{{ __('cod_remit.errors.'.$wrong[(string) $line->id]['reason'], $wrong[(string) $line->id]['values']) }}</p>@endisset</td>
                            <td><input type="checkbox" name="drop[]" value="{{ $line->id }}" class="h-5 w-5" aria-label="{{ __('cod_remit.drop') }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @if ($more->isNotEmpty())
            <details class="card">
                <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('cod_remit.add', ['count' => Display::number($more->count())]) }}</summary>
                <ul class="mt-2 grid gap-1 text-sm sm:grid-cols-2">
                    @foreach ($more as $o)
                        <li><label class="flex items-center gap-2"><input type="checkbox" name="add[]" value="{{ $o->order_id }}" class="h-5 w-5"> <span class="font-mono">{{ $o->number }}</span> {{ $o->buyer_name }} · {{ Money::show($o->left) }}</label></li>
                    @endforeach
                </ul>
            </details>
        @endif

        <section class="card grid gap-3 sm:grid-cols-2">
            <x-form.number name="other_charge" :label="__('cod_remit.fields.other_charge')" :value="$remit->other_charge_paisa > 0 ? Money::toTaka($remit->other_charge_paisa) : null" :help="__('cod_remit.other_charge_help')" />
            <x-form.select name="charge_category_id" :label="__('cod_remit.fields.charge_category_id')" :value="$remit->charge_category_id" :options="$categories['expense']" />
            <x-form.number name="came" :label="__('cod_remit.fields.came')" :value="Money::toTaka($remit->came_paisa)" :help="__('cod_remit.came_help')" required />
            <x-form.select name="extra_category_id" :label="__('cod_remit.fields.extra_category_id')" :value="$remit->extra_category_id" :options="$categories['income']" :help="__('cod_remit.extra_help')" />
            <x-form.text name="note" :label="__('cod_remit.fields.note')" :value="$remit->note" maxlength="500" />
        </section>

        <section class="card text-sm">
            @include('cod_remits::panel._sums')
            @foreach (collect($problems)->whereNull('line') as $problem)<p class="mt-2 text-amber-800">{{ __('cod_remit.errors.'.$problem['reason'], $problem['values']) }}</p>@endforeach
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="submit" name="do" value="save" class="btn-secondary">{{ __('cod_remit.save') }}</button>
                @if (Access::allows('commerce.seller.remit.confirm'))<button type="submit" name="do" value="confirm" class="btn-primary">{{ __('cod_remit.confirm') }}</button>@else<p class="help">{{ __('cod_remit.ask_manager') }}</p>@endif
            </div>
            <p class="help">{{ __('cod_remit.confirm_help') }}</p>
        </section>
    </form>
    @include('cod_remits::panel._left_out')
    <form method="POST" action="{{ route('panel.cod_remits.destroy', $remit) }}" class="mt-4">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('cod_remit.delete') }}</button></form>
</x-layouts.panel>
