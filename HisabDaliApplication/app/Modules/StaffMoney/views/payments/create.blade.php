{{--
    M79.09 Pay one employee, or the ticked ones, from one account
    (/panel/staff_payments/create, ?employee= one, ?run= a salary sheet).
    Needs $rows, $one, $runId, $runLabel, $accounts, $account, $today, $key,
    $nextMonth. Added by hand (batch 19).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $ticked = \App\Support\TickBox::picked('people', $one || $runId ? $rows->map(fn ($r) => (string) $r['employee']->id)->all() : []);
    $title = $one ? __('staff_payments.new_one', ['name' => $rows[0]['employee']->displayName()]) : ($runId ? __('staff_payments.new_run', ['run' => $runLabel]) : __('staff_payments.new'));
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.staff_book.index') }}" class="btn-link !px-0">← {{ __('staff_money.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if (! $one)<p class="mt-1 text-sm text-gray-600">{{ __('staff_payments.new_intro') }}</p>@endif
    @foreach (['amounts', 'people', 'money', 'key'] as $field) @error($field)<p class="card error mt-3" role="alert">{{ $message }}</p>@enderror @endforeach

    @if ($rows->isEmpty())<p class="card mt-4 text-gray-600">{{ __('staff_payments.nobody_owed') }}</p>
    @else
        <form method="POST" action="{{ route('panel.staff_payments.store') }}" class="mt-4 max-w-4xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="key" value="{{ old('key', $key) }}">
            @unless ($one){{ \App\Support\TickBox::mark('people') }}@endunless
            @if ($runId)<input type="hidden" name="run_id" value="{{ $runId }}">@endif
            <div class="card overflow-x-auto p-0"><table class="table">
                <thead><tr>@unless ($one)<th class="w-10"><input type="checkbox" class="h-5 w-5 rounded border-gray-300" aria-label="{{ __('staff_payments.tick_all') }}" onclick="document.querySelectorAll('[data-person]').forEach((b) => { b.checked = this.checked })" @checked(count($ticked) === $rows->count())></th>@endunless<th>{{ __('staff_payments.fields.employee') }}</th><th class="text-right">{{ __('staff_money.owed') }}</th><th class="w-48">{{ __('staff_payments.fields.amount') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    @php $id = (string) $row['employee']->id; @endphp
                    <tr>
                        @if ($one)<input type="hidden" name="people[]" value="{{ $id }}">@else<td><input type="checkbox" data-person id="person_{{ $id }}" name="people[]" value="{{ $id }}" class="h-5 w-5 rounded border-gray-300" @checked(in_array($id, $ticked, true))></td>@endif
                        <td><label for="person_{{ $id }}" class="font-medium">{{ $row['employee']->displayName() }}</label><span class="block text-xs text-gray-500">{{ Display::digits($row['employee']->number) }}@if ($row['employee']->post) · {{ $row['employee']->post->name }}@endif</span></td>
                        <td class="whitespace-nowrap text-right">{{ Money::signed($row['owed']) }}@if ($runId && $row['open'] !== $row['owed'])<span class="block text-xs text-gray-500">{{ __('staff_payments.open') }} {{ Money::show($row['open']) }}</span>@endif</td>
                        <td><x-form.number :name="'amounts['.$id.']'" :id="'amount_'.$id" :value="$row['open'] > 0 ? Money::toTaka($row['open']) : null" :aria-label="__('staff_payments.fields.amount').': '.$row['employee']->displayName()" /></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.select name="account_id" :label="__('staff_payments.fields.account_id')" :options="$accounts" :value="$account" required />
                @include('funds::partials.pick')
                <x-form.date name="day" :label="__('staff_payments.fields.day')" :value="$today" :max="$today" required />
                <x-form.text name="reference" :label="__('staff_payments.fields.reference')" maxlength="60" :help="__('staff_payments.help.reference')" />
                <x-form.text name="note" :label="__('staff_payments.fields.note')" maxlength="200" />
            </section>
            @if ($one)
                <section class="card" aria-labelledby="more-title"><h2 id="more-title" class="font-semibold">{{ __('staff_payments.more.title') }}</h2>
                    <div class="grid gap-4 sm:grid-cols-3"><x-form.checkbox name="more" :label="__('staff_payments.more.label')" :help="__('staff_payments.more.help')" /><x-form.number name="months" :label="__('staff_payments.fields.months')" :value="1" :decimals="0" /><x-form.text type="month" name="first_month" :label="__('staff_payments.fields.first_month')" :value="$nextMonth" /></div></section>
            @endif
            <button type="submit" class="btn-primary">{{ __('staff_money.pay') }}</button>
        </form>
    @endif
</x-layouts.panel>
