{{-- M49.03 Instalments of a day: everybody who is expected, an empty box each, one press. Needs what CoopLoanMoneyController::sheet gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('coop_loans.sheet.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coop_loans.sheet.title') }}</h1>
    @include('coop_loans::partials.nav', ['at' => 'sheet'])
    <form method="GET" action="{{ route('panel.coop_loans.sheet') }}" class="mb-3 flex flex-wrap items-end gap-2">@if ($all)<input type="hidden" name="all" value="1">@endif<x-form.date name="day" id="show_day" :label="__('coop_loans.sheet.day')" :value="$day" :max="$today" /><button type="submit" class="btn-secondary">{{ __('coop_loans.sheet.go') }}</button>
        <a href="{{ route('panel.coop_loans.sheet', array_filter(['day' => $day === $today ? null : $day, 'all' => $all ? null : 1])) }}" class="py-2 text-sm underline">{{ __('coop_loans.sheet.'.($all ? 'show_due' : 'show_all')) }}</a></form>
    @foreach (['coop', 'form_key', 'sums'] as $box)@error($box)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($rows === [])<p class="card text-gray-600">{{ $all ? __('coop_loans.none.running') : __('coop_loans.sheet.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.coop_loans.sheet.save') }}" class="space-y-4" novalidate autocomplete="off">@csrf <input type="hidden" name="form_key" value="{{ $key }}">
            <p class="text-sm text-gray-700">{{ __('coop_loans.sheet.help') }}</p>
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $id => $row)<li class="flex items-start justify-between gap-3 px-4 py-3">
                <label for="sum_{{ $id }}" class="min-w-0"><span class="block text-base font-medium">{{ $row['loan']->party?->name }}</span><span class="block text-gray-600">{{ $row['loan']->numberLabel() }}</span>
                    @if ($row['due'] > 0)<span @class(['block', 'text-amber-800' => $row['late'] > 0])>{{ __('coop_loans.sheet.due', ['sum' => Money::show($row['due'])]) }}@if ($row['late_days'] > 0), {{ __('coop_loans.show.late', ['n' => Display::number($row['late_days'])]) }}@endif</span>@endif<span class="block text-xs text-gray-600">{{ __('coop_loans.sheet.left', ['sum' => Money::show($row['left'])]) }}</span></label>
                <span class="w-32 shrink-0"><x-form.number :name="'sums['.$id.']'" :id="'sum_'.$id" :aria-label="__('coop_loans.sheet.fill')" :placeholder="Display::number(Money::toTaka($row['due'] ?: ($row['next']['left'] ?? 0)))" /></span></li>@endforeach</ul>
            <div class="grid max-w-2xl gap-4 sm:grid-cols-2"><x-form.select name="account_id" :label="__('coop_loans.fields.account_in')" :options="$accounts" :value="$cash" required /><x-form.date name="day" :label="__('coop_loans.fields.day')" :value="$day" :max="$today" required /></div>
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('coop_loans.sheet.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
