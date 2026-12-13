{{--
    M06.01 Crop cycle detail, summary tab (FR-M06.01-05): area and sown
    area, planned against actual dates, landlord share, work counts, cost
    from the ledger (expense lines tagged with this cycle, 5900 shown as
    moved to stock), budget use (MSG-M06.01-10). Cost only for holders of
    core.report.money.view. Written by hand.
--}}
@php
    use App\Support\Display;
    use App\Modules\Assets\Support\AreaUnits;
    use App\Modules\CropCycles\Support\CropCycleService;
    use App\Modules\Ledger\Support\Money;
    $fields = $cycle->fields();
    $toneClass = ['red' => 'text-red-700', 'amber' => 'text-amber-700', 'plain' => 'text-gray-700', 'none' => 'text-gray-700'];
@endphp

<div class="grid gap-4 lg:grid-cols-2">
    <dl class="card grid gap-x-6 gap-y-3 sm:grid-cols-[11rem_1fr] content-start">
        <dt class="font-medium text-gray-600">{{ __('crop_cycles.fields.asset_id') }}</dt>
        <dd>{{ $cycle->asset?->label() }}</dd>
        <dt class="font-medium text-gray-600">{{ __('crop_cycles.fields.crop_id') }}</dt>
        <dd>{{ $cycle->crop?->label() }}@if ($cycle->variety) · {{ $cycle->variety->label() }}@endif</dd>
        <dt class="font-medium text-gray-600">{{ __('crop_cycles.summary.area') }}</dt>
        <dd>{{ $business ? CropCycleService::areaText($business, $cycle->area_dec !== null ? (float) $cycle->area_dec : null, $cycle->area_value, $cycle->area_unit) : '' }}</dd>
        @if ($sown !== null && $sown > 0)
            <dt class="font-medium text-gray-600">{{ __('crop_cycles.summary.sown') }}</dt>
            <dd>{{ AreaUnits::show($sown, $business) }}</dd>
        @endif
        @if ($cycle->party)
            <dt class="font-medium text-gray-600">{{ __('crop_cycles.summary.share') }}</dt>
            <dd>{{ $cycle->party->name }}@if (($fields['share_pct'] ?? null) !== null) · {{ Display::number($fields['share_pct']) }}% ({{ __('crop_cycles.share_of.'.($fields['share_applies_to'] ?? 'main_only')) }})@endif</dd>
        @endif
        @foreach ($defs as $def)
            @php $value = $fields[$def->field_key] ?? null; @endphp
            @if ($value !== null && $value !== '' && $value !== [])
                <dt class="font-medium text-gray-600">{{ $def->label() }}</dt>
                <dd>{{ \App\Support\Fields\CustomFields::display($def, $value) }}</dd>
            @endif
        @endforeach
    </dl>

    <div class="card !p-0 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="text-left text-gray-500 border-b border-gray-100">
                <tr>
                    <th class="px-4 py-2.5 font-normal"></th>
                    <th class="px-4 py-2.5 font-normal">{{ __('crop_cycles.summary.planned') }}</th>
                    <th class="px-4 py-2.5 font-normal">{{ __('crop_cycles.summary.actual') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr class="border-b border-gray-50">
                    <th class="px-4 py-2 font-normal text-gray-600 text-left">{{ __('crop_cycles.summary.start') }}</th>
                    <td class="px-4 py-2">{{ Display::date($cycle->planned_start_on) }}</td>
                    <td class="px-4 py-2">{{ $cycle->status === 'planned' ? '—' : Display::date($cycle->starts_on) }}</td>
                </tr>
                <tr class="border-b border-gray-50">
                    <th class="px-4 py-2 font-normal text-gray-600 text-left">{{ __('crop_cycles.summary.end') }}</th>
                    <td class="px-4 py-2">{{ Display::date($cycle->planned_end_on) ?: '—' }}</td>
                    <td class="px-4 py-2">{{ Display::date($cycle->ends_on) ?: '—' }}</td>
                </tr>
                <tr class="border-b border-gray-50">
                    <th class="px-4 py-2 font-normal text-gray-600 text-left">{{ __('crop_cycles.summary.yield') }}</th>
                    <td class="px-4 py-2">@if ($cycle->planned_qty !== null){{ Display::quantity($cycle->planned_qty) }} {{ $cycle->planned_qty_unit ? \App\Support\Fields\CustomFields::unitName($cycle->planned_qty_unit) : '' }}@else — @endif</td>
                    <td class="px-4 py-2 text-xs text-gray-500">{{ __('crop_cycles.summary.harvest_standin') }}@if (Route::has('panel.harvests.index') && \App\Support\Access\Access::allows('agri.harvest.harvest.view')) · <a href="{{ route('panel.harvests.index', ['operation_id' => $cycle->getKey()]) }}" class="btn-link">{{ __('crop_cycles.summary.harvest') }}</a>@endif</td>
                </tr>
                @if ($canMoney)
                    <tr>
                        <th class="px-4 py-2 font-normal text-gray-600 text-left">{{ __('crop_cycles.summary.cost_row') }}</th>
                        <td class="px-4 py-2">{{ $cost['budget'] ? Display::money(Money::toTaka($cost['budget'])) : '—' }}</td>
                        <td class="px-4 py-2">{{ Display::money(Money::toTaka($cost['total'])) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</div>

@if ($counts !== [])
    <section class="card mt-4">
        <h2 class="font-semibold mb-2">{{ __('crop_cycles.summary.activities') }}</h2>
        <ul class="text-sm space-y-1">
            @foreach ($counts as $row)
                <li>
                    @if ($row['qty'] !== null && $row['unit'])
                        {{ __('activities.msg.type_summary', ['type' => __('activities.types.'.$row['type']), 'count' => Display::number($row['count']), 'qty' => Display::quantity($row['qty']).' '.AreaUnits::name($row['unit'])]) }}
                    @else
                        {{ __('activities.msg.type_count', ['type' => __('activities.types.'.$row['type']), 'count' => Display::number($row['count'])]) }}
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if (($plan['has_plan'] ?? false) && ($plan['counted'] ?? 0) + ($plan['unplanned'] ?? 0) > 0)
    <p class="card !p-3 mt-4 text-sm">{{ __('crop_cycles.calendar.summary', [
        'on_time' => Display::number($plan['on_time']), 'counted' => Display::number($plan['counted']),
        'off_time' => Display::number($plan['off_time']), 'missed' => Display::number($plan['missed']),
        'unplanned' => Display::number($plan['unplanned']),
    ]) }}</p>
@endif

@if ($canMoney)
    <section class="card mt-4">
        <h2 class="font-semibold mb-2">{{ __('crop_cycles.summary.cost') }}</h2>
        @if ($cost['by_account'] === [] && $cost['moved'] === 0)
            <p class="text-sm text-gray-600">{{ __('crop_cycles.summary.no_cost') }}</p>
        @else
            <div class="grid grid-cols-3 gap-3 mb-3 text-center">
                <div><p class="text-xs text-gray-500">{{ __('crop_cycles.summary.cost') }}</p><p class="font-semibold">{{ Display::money(Money::toTaka($cost['total'])) }}</p></div>
                <div><p class="text-xs text-gray-500">{{ __('crop_cycles.summary.moved') }}</p><p class="font-semibold">{{ Display::money(Money::toTaka($cost['moved'])) }}</p></div>
                <div><p class="text-xs text-gray-500">{{ __('crop_cycles.summary.left') }}</p><p class="font-semibold">{{ Display::money(Money::toTaka($cost['left'])) }}</p></div>
            </div>
            <h3 class="text-sm font-medium text-gray-600 mb-1">{{ __('crop_cycles.summary.by_account') }}</h3>
            <table class="w-full text-sm">
                <tbody>
                    @foreach ($cost['by_account'] as $row)
                        <tr class="border-b border-gray-50">
                            <td class="py-1.5"><span class="font-mono text-xs text-gray-500">{{ Display::digits($row['code']) }}</span> {{ $row['name'] }}</td>
                            <td class="py-1.5 text-right">{{ Display::money(Money::toTaka($row['amount'])) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($cost['used_pct'] !== null)
            <p class="mt-3 text-sm {{ $toneClass[$cost['tone']] }}">{{ __('crop_cycles.msg.budget_used', ['pct' => Display::number($cost['used_pct']), 'cost' => Display::money(Money::toTaka($cost['total'])), 'budget' => Display::money(Money::toTaka($cost['budget']))]) }}</p>
        @endif
        @if ($unposted > 0)
            <p class="mt-2 text-xs text-gray-500">{{ __('crop_cycles.summary.unposted') }}: {{ Display::money(Money::toTaka($unposted)) }}</p>
        @endif
    </section>
@endif

@includeIf('input_use::partials.cycle_inputs', ['cycle' => $cycle])
@includeIf('crop_uses::partials.cycle_uses', ['cycle' => $cycle])

@allowed('agri.crop_cycle.cycle.delete')
    @if ($cycle->status === 'planned')
        <form method="POST" action="{{ route('panel.crop_cycles.destroy', $cycle) }}" class="mt-4"
              onsubmit="return confirm(@js(__('ui.confirm_delete', ['item' => __('crop_cycles.singular')])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-link !text-red-700 text-sm">{{ __('ui.delete') }}</button>
        </form>
    @endif
@endallowed
