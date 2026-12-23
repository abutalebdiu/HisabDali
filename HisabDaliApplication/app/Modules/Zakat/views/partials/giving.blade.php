{{-- M13.19 What was given, and writing more: $sheet, $payments, $sources (accounts of the open business), $formKey. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Requests\GiveRequest;
    use App\Modules\Zakat\Support\Givings;
    use App\Modules\Zakat\Support\ZakatSettings;
    use App\Support\Access\Access;
    use App\Support\Access\CurrentBusiness;
    use App\Support\Display;

    $pay = Access::allows('core.ledger.zakat.pay');
    $names = array_map(fn (string $name) => __('zakat.give.from_business', ['name' => CurrentBusiness::get()->name]).': '.$name, $sources);
    $from = $sheet->isPersonal() ? [GiveRequest::OWN => __('zakat.give.own')] + $names : $names + [GiveRequest::OWN => __('zakat.give.own')];
@endphp
<section id="give" class="card mb-4" aria-labelledby="give-title">
    <h2 id="give-title" class="font-semibold">{{ __('zakat.give.title') }}</h2>
    <p class="text-sm text-gray-600">{{ __('zakat.give.help') }}</p>
    @if ($payments === [])
        <p class="mt-2 text-sm text-gray-500">{{ __('zakat.give.none') }}</p>
    @else
        <ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($payments as $p)
                @php($stands = $p->stands())
                <li class="py-2">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="min-w-0 break-words">{{ Display::date($p->paid_on) }} · {{ $p->voucher ? Display::digits((string) $p->voucher->number) : __('zakat.give.pocket') }}@if ($p->whom() !== '') · {{ $p->whom() }}@endif</span>
                        <span @class(['shrink-0 font-medium', 'text-gray-400 line-through' => ! $stands])>{{ Money::show($p->paisa()) }}</span>
                    </div>
                    @if (! $stands)
                        <p class="text-xs text-gray-500">{{ __('zakat.give.undone') }}</p>
                    @elseif ($pay)
                        <details class="mt-1">
                            <summary class="cursor-pointer text-xs text-gray-600">{{ __('zakat.give.undo') }}</summary>
                            <form method="POST" action="{{ route('panel.zakat.undo', [$sheet, $p]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="min-w-0 grow"><label for="reason_{{ $loop->index }}" class="label">{{ __('zakat.fields.reason') }}</label><input type="text" id="reason_{{ $loop->index }}" name="reason" class="input" maxlength="250" required></div>
                                <button type="submit" class="btn-secondary">{{ __('zakat.give.undo') }}</button>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
        @error('reason')<p class="error">{{ $message }}</p>@enderror
    @endif

    @if ($pay && $sheet->state !== 'replaced')
        <form method="POST" action="{{ route('panel.zakat.give', $sheet) }}" class="mt-3 grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-2" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}">
            <x-form.number name="amount" :label="__('zakat.fields.amount')" required />
            <x-form.date name="paid_on" :label="__('zakat.fields.paid_on')" :value="ZakatSettings::today()" required />
            <div>
                <label for="source" class="label">{{ __('zakat.fields.source') }}</label>
                <select id="source" name="source" class="input">@foreach ($from as $key => $label)<option value="{{ $key }}" @selected(old('source') === (string) $key)>{{ $label }}</option>@endforeach</select>
                @error('source')<p class="error">{{ $message }}</p>@enderror
            </div>
            <x-form.text name="whom" :label="__('zakat.fields.whom')" maxlength="120" />
            <div class="sm:col-span-2">
                <p class="help mb-2">{{ $sources !== [] ? __('zakat.give.voucher_help') : __('zakat.give.only_own') }}</p>
                <button type="submit" class="btn-primary">{{ __('zakat.give.button') }}</button>
            </div>
        </form>
    @endif
</section>
