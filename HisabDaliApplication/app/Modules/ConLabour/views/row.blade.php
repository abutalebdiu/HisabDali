{{-- M45.03 One row of attendance: change or cancel. Needs $row, $detail, $site, $projects, $owed, $mayUndo. Added by hand (batch 28). --}}
@php use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; $gang = (bool) $detail?->is_gang; @endphp
<x-layouts.panel :title="__('con_labour.row.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.day', [$site->getKey(), $row->worked_on->toDateString()]) }}" class="btn-link !px-0">← {{ $site->name }} · {{ Display::date($row->worked_on) }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $row->party?->name }}</h1>
    <p class="mb-3 text-gray-700">{{ Money::show((int) $row->amount_paisa) }}@if ($row->isCancelled()) · <span class="text-red-700">{{ __('con_labour.row.cancelled') }}</span>@endif</p>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @if (! $row->isCancelled())
        @if ($row->pay_basis === 'day')
        <form method="POST" action="{{ route('panel.con_labour.row.update', $row) }}" class="card mb-4 max-w-3xl space-y-3" novalidate>
            @csrf @method('PUT')
            <p class="text-sm text-gray-600">{{ __('con_labour.row.help') }}</p>
            <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2"><x-form.select name="project_id" :label="__('con_labour.fields.project_id')" :options="$projects" :value="(string) $site->getKey()" required /></div>
                <x-form.date name="day" :label="__('con_labour.fields.day')" :value="$row->worked_on->toDateString()" required />
                <x-form.select name="mark" :label="__('con_labour.fields.mark')" :options="collect(__('con_labour.marks'))->except('absent')" :value="$row->day_portion" required />
                @if ($gang)
                    <x-form.select name="trade" :label="__('con_labour.fields.trade')" :options="ConLabourSettings::tradeOptions()" :value="$detail->trade" />
                    <x-form.number name="headcount" :label="__('con_labour.fields.headcount')" :value="$row->headcount" :decimals="0" required />
                @endif
                <x-form.number name="rate" :label="__('con_labour.fields.'.($gang ? 'gang_rate' : 'rate'))" :value="Money::toTaka((int) $row->rate_paisa)" required />
                @unless ($gang)
                    <x-form.number name="overtime" :label="__('con_labour.fields.overtime')" :value="$detail?->overtime_hours" />
                    <x-form.number name="overtime_rate" :label="__('con_labour.fields.overtime_rate')" :value="$detail?->overtime_rate_paisa === null ? null : Money::toTaka($detail->overtime_rate_paisa)" />
                @endunless
                <div class="col-span-2"><x-form.text name="work" :label="__('con_labour.fields.work')" :value="$row->work" maxlength="80" /></div>
            </div>
            <button type="submit" class="btn-primary">{{ __('con_labour.buttons.keep') }}</button>
        </form>
        @endif
        @if ($mayUndo)@include('con_labour::partials.undo', ['action' => route('panel.con_labour.row.cancel', $row), 'title' => __('con_labour.buttons.cancel_row'), 'help' => __('con_labour.row.cancel_help')])@endif
    @endif
</x-layouts.panel>
