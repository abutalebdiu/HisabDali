{{-- M79.05 One employee in a sheet. Needs $run, $line, $structure (the pay that counts, while it is open), $settings, $days, $changes, $paid. Added by hand (batch 19). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Payroll\Support\Payslips; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $edit = $run->isOpen() && Access::allows('hr.salary.manage');
    $typed = (array) $line->inputs;
    $qty = fn (?int $n) => $n ? rtrim(rtrim(intdiv($n, 1000).'.'.str_pad((string) ($n % 1000), 3, '0', STR_PAD_LEFT), '0'), '.') : null;
    $parts = (array) ($line->facts['parts'] ?? []);
@endphp
<x-layouts.panel :title="$line->name.' · '.$run->title()">
    <a href="{{ route('panel.payroll.show', $run) }}" class="btn-link !px-0">← {{ $run->title() }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $line->name }}</h1><p class="text-sm text-gray-600">{{ Display::digits($line->number) }}@if ($line->post) · {{ $line->post }}@endif · {{ $run->title() }} @include('payroll::partials.state', ['state' => $run->state])</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($run->isApproved())<a href="{{ route('panel.payroll.slip', [$run, $line]) }}" class="btn-primary">{{ __('payroll.run.slip') }}</a>@endif
            <a href="{{ route('panel.salaries.show', $line->employee_id) }}" class="btn-secondary">{{ __('payroll.salaries.title') }}</a>
        </div>
    </div>
    @error('run')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror
    @error('month')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror
    @if ($line->warnings)<div class="card mb-4 border-amber-300 bg-amber-50">@include('payroll::partials.warnings')</div>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card overflow-x-auto p-0" aria-labelledby="made-title">
                <h2 id="made-title" class="px-4 pt-4 font-semibold">{{ __('payroll.run.made_of') }}</h2>
                <table class="table mt-2"><tbody>
                    @forelse ((array) $line->items as $item)
                        <tr><td>{{ Payslips::itemName($item) }}@if ($note = Payslips::note($item)) <span class="text-xs text-gray-500">{{ $note }}</span>@endif</td><td class="text-right whitespace-nowrap">{{ $item['side'] === 'earn' ? '' : '−' }}{{ Money::show((int) $item['amount']) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="text-gray-600">{{ __('payroll.run.nothing') }}</td></tr>
                    @endforelse
                    <tr class="font-semibold"><td>{{ __('payroll.sheet.net') }}</td><td class="text-right whitespace-nowrap">{{ Money::show($line->net_paisa) }}</td></tr>
                    @if ($paid > 0)<tr><td>{{ __('payroll.sheet.paid') }}</td><td class="text-right whitespace-nowrap">{{ Money::show($paid) }}</td></tr>@endif
                </tbody></table>
            </section>

            @include('staff_funds::partials.line_kept')

            @if ($edit && $structure && in_array($structure->kind, ['piece', 'commission'], true) && ! \App\Modules\SalonCommission\Support\Commission::fromSalon($structure))
                <section class="card" aria-labelledby="typed-title">
                    <h2 id="typed-title" class="mb-3 font-semibold">{{ __('payroll.run.typed') }}</h2>
                    <form method="POST" action="{{ route('panel.payroll.typed', [$run, $line]) }}" class="space-y-3" novalidate>
                        @csrf @method('PUT')
                        <div class="grid gap-4 sm:grid-cols-2">
                            @if ($structure->kind === 'piece')
                                @foreach ($structure->pieces as $piece)<x-form.number :name="'pieces['.$piece['id'].']'" :label="$piece['name'].(($piece['unit'] ?? null) ? ' ('.$piece['unit'].')' : '').' · '.Money::show($piece['rate_paisa'])" :value="$qty($typed['pieces'][$piece['id']] ?? null)" :decimals="3" />@endforeach
                            @else
                                <x-form.number name="commission" :label="__('payroll.fields.commission')" :value="isset($typed['commission_paisa']) ? Money::toTaka($typed['commission_paisa']) : null" />
                            @endif
                        </div>
                        <x-form.text name="reason" id="typed_reason" :label="__('payroll.run.typed_why')" maxlength="200" />
                        <button type="submit" class="btn-primary">{{ __('payroll.run.typed_do') }}</button>
                    </form>
                </section>
            @endif

            @if ($edit || $changes->isNotEmpty())
                <section class="card" aria-labelledby="changes-title">
                    <h2 id="changes-title" class="mb-3 font-semibold">{{ __('payroll.run.changes') }}</h2>
                    <ul class="mb-3 divide-y divide-gray-100 text-sm">
                        @foreach ($changes as $change)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span @class(['line-through text-gray-500' => $change->removed_at])>{{ __('payroll.change_kinds.'.$change->kind) }}: {{ Money::show($change->amount_paisa) }} · {{ $change->reason }} <span class="text-xs text-gray-500">{{ $change->writer?->name }}</span></span>
                                @if ($change->removed_at)<span class="text-xs text-gray-500">{{ __('payroll.run.change_removed') }}</span>
                                @elseif ($edit)<form method="POST" action="{{ route('panel.payroll.unchange', [$run, $line, $change->id]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-red-700">{{ __('payroll.run.change_remove') }}</button></form>@endif</li>
                        @endforeach
                    </ul>
                    @if ($edit)
                        <form method="POST" action="{{ route('panel.payroll.change', [$run, $line]) }}" class="space-y-3" novalidate>
                            @csrf
                            <div class="grid gap-4 sm:grid-cols-3"><x-form.select name="kind" :label="__('payroll.fields.change_kind')" :options="__('payroll.change_kinds')" required /><x-form.number name="amount" :label="__('payroll.fields.amount')" required /><x-form.text name="reason" id="change_reason" :label="__('payroll.fields.reason')" maxlength="200" required /></div>
                            @if ($settings['fine_max_percent'] > 0)<p class="help">{{ __('payroll.run.fine_help', ['percent' => Display::number($settings['fine_max_percent'])]) }}</p>@endif
                            <button type="submit" class="btn-secondary">{{ __('payroll.run.change_do') }}</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>
        <aside class="space-y-4">
            @if ($days)<section class="card text-sm"><h2 class="mb-2 font-semibold">{{ __('payroll.run.days') }}</h2><dl class="grid grid-cols-[1fr_auto] gap-y-1">@foreach ($days as $d)<dt class="text-gray-500">{{ $d['name'] }}</dt><dd class="text-right font-medium">{{ $d['value'] }}</dd>@endforeach</dl></section>@endif
            @if (count($parts) > 1)<section class="card text-sm"><h2 class="mb-2 font-semibold">{{ __('payroll.run.parts') }}</h2>@foreach ($parts as $part)<p>{{ Display::date(Carbon::parse($part['from'])) }} – {{ Display::date(Carbon::parse($part['to'])) }}: {{ __('hr.pay_kinds.'.$part['kind']) }}, {{ Money::show((int) $part['basic_paisa']) }}</p>@endforeach</section>@endif
        </aside>
    </div>
</x-layouts.panel>
