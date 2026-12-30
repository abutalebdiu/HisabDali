{{-- M30.02 One record, its voucher, its next date, taking it back. Needs $record, $mayCancel, $least, $entry, $open. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\Units; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Display; use Carbon\CarbonImmutable;
    $unit = $record->unitRow; $batch = $record->batch; $who = $batch ? $unit->asset->name.': '.$batch->operation->title : $unit->label();
@endphp
<x-layouts.panel :title="__('livestock.records.'.$record->kind)">
    <a href="{{ $batch ? route('panel.livestock.batches.show', $batch) : route('panel.livestock.show', $unit) }}" class="btn-link !px-0">← {{ $who }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock.records.'.$record->kind) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($record->done_on), $record->creator ? __('livestock.by', ['name' => $record->creator->name]) : null, $record->detail('owner') ? __('livestock.from_books') : null])) }}</p>
    @if ($record->isCancelled())<p class="card mb-4 text-sm text-red-700" role="status">{{ __('livestock.cancelled', ['day' => Display::date($record->cancelled_at->setTimezone('Asia/Dhaka')), 'name' => $record->canceller?->name ?? '', 'reason' => $record->cancel_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl space-y-1 text-sm">
        <p class="text-base font-medium">@include('livestock::partials.what', ['r' => $record])</p>
        @foreach (['seen', 'by_whom'] as $k)@if ($record->detail($k))<p><span class="text-gray-600">{{ __('livestock.fields.'.$k) }}:</span> {{ $record->detail($k) }}</p>@endif @endforeach
        @if ($record->cost_paisa && \App\Modules\Livestock\Support\StockPick::seesCost())<p><span class="text-gray-600">{{ __('livestock.fields.cost') }}:</span> {{ Money::show($record->cost_paisa) }}</p>@endif
        @foreach ((array) $record->detail('wait', []) as $what => $until)<p @class(['text-red-700' => ! $record->isCancelled()])>{{ __('livestock.waiting', ['what' => __('livestock.waits.'.$what), 'day' => Display::date(CarbonImmutable::parse($until)), 'medicine' => (string) $record->detail('name', '')]) }}</p>@endforeach
        @if ($record->kind !== 'note' && $record->detail('note'))<p class="whitespace-pre-line text-gray-700">{{ $record->detail('note') }}</p>@endif
        @if ($record->voucher && VoucherAccess::canView($record->voucher->voucher_type))<p><a href="{{ route('panel.vouchers.show', $record->voucher) }}" class="btn-link !px-0">{{ __('livestock.voucher', ['number' => $record->voucher->number]) }}</a></p>@endif
        @if ($entry)<p>@if (Route::has('panel.farm_knowledge.show') && \App\Support\Access\Access::allows('agri.advice.knowledge.view') && \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M27'))<a href="{{ route('panel.farm_knowledge.show', $entry) }}" class="btn-link !px-0">{{ $entry->name() }}</a>@else{{ $entry->name() }}@endif</p>@endif
    </section>
    @if ($record->next_on && ! $record->isCancelled())
        <section class="card mb-4 max-w-2xl text-sm">
            <p class="font-medium">{{ __('livestock.care.'.$record->kind, ['name' => $record->detail('name', '')]) }}: {{ Display::date($record->next_on) }}</p>
            @if ($record->answered_by)<p class="mt-1"><a href="{{ route('panel.livestock.records.show', $record->answered_by) }}" class="btn-link !px-0">{{ __('livestock.answered') }}</a></p>
            @elseif ($record->next_dropped_at)<p class="mt-1 text-gray-600">{{ __('livestock.dropped') }}</p>@endif
            @if ($open)
                @allowed('agri.livestock.record.create')
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if (! $record->next_dropped_at)<a href="{{ route('panel.livestock.records.create', ['of' => Units::key($unit, $batch), 'kind' => $record->kind === 'breeding' ? 'birth' : $record->kind, 'answers' => $record->getKey()]) }}" class="btn-primary">{{ __($record->kind === 'breeding' ? 'livestock.born_now' : 'livestock.given_now') }}</a>@endif
                        <form method="POST" action="{{ route('panel.livestock.records.next', $record) }}">@csrf @if ($record->next_dropped_at)<input type="hidden" name="again" value="1">@endif<button type="submit" class="btn-secondary">{{ __($record->next_dropped_at ? 'livestock.needed_again' : 'livestock.not_needed') }}</button></form>
                    </div>
                @endallowed
            @endif
        </section>
    @endif
    @if ($mayCancel)
        @if ($record->detail('group') > 1)<p class="mb-2 max-w-2xl text-sm text-gray-600">{{ __('livestock.together'.($unit->isPond() ? '_ponds' : ''), ['n' => Display::number($record->detail('group'))]) }}</p>@endif
        <details class="card max-w-2xl" @if ($errors->any() || session('error')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('livestock.cancel_record') }}</summary>
            <form method="POST" action="{{ route('panel.livestock.records.cancel', $record) }}" class="mt-3 space-y-3" novalidate>@csrf
                <x-form.textarea name="reason" :label="__('livestock.fields.reason')" required minlength="{{ $least }}" maxlength="200" :help="__('livestock.help.cancel')" />
                @foreach (['heads', 'batch', 'done_on'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
                <button type="submit" class="btn-danger">{{ __('livestock.cancel_record') }}</button>
            </form>
        </details>
    @endif
</x-layouts.panel>
