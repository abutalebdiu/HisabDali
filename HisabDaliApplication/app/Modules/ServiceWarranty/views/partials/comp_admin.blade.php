{{-- M81.13 On the admin's page of a complaint about a service: a sum for the buyer, decided, handed over by hand and written down here. Needs $complaint. Draws nothing for other complaints. Added by hand (batch 24). --}}
@php
    use App\Modules\Complaints\Models\Complaint; use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceWarranty\Models\ServiceCompensation as Row; use App\Modules\ServiceWarranty\Support\Compensations;
    use App\Modules\ServiceWarranty\Support\Warranty; use App\Support\Display;
    $compHere = $complaint->isService() && $complaint->isBy(Complaint::BUYER);
    $compRows = $compHere ? Row::query()->where('service_booking_id', Warranty::root($complaint->booking)->getKey())->with('decider')->orderByDesc('decided_at')->get() : collect();
    $compWhy = $compHere ? Compensations::whyNot($complaint) : null; $c = fn (string $key, array $fill = []) => __('service_warranty.comp.'.$key, $fill);
@endphp
@if ($compHere)
    <section class="card space-y-3" id="comp">
        <h2 class="font-semibold">{{ $c('title') }}</h2>
        @error('comp')<p class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        @foreach ($compRows as $row)
            <div class="rounded-xl bg-gray-50 p-4 text-sm">
                <p class="flex flex-wrap items-center gap-2"><span class="text-lg font-semibold">{{ Money::show($row->amount_paisa) }}</span> <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-amber-100 text-amber-900' => $row->state === 'decided', 'bg-emerald-100 text-emerald-800' => $row->state === 'paid', 'bg-gray-200 text-gray-700' => $row->state === 'cancelled'])>{{ $c('states.'.$row->state) }}</span> <span class="text-xs text-gray-500">{{ W::time($row->decided_at) }}@if ($row->decider), {{ $row->decider->name }}@endif</span></p>
                <p class="mt-1 break-words">{{ $row->reason }}</p>
                @if ($row->paid_at)<p class="mt-1 text-gray-700">{{ $c('from_short.'.$row->paid_from) }}, {{ $c('methods.'.$row->method) }}, <span class="font-mono">{{ $row->reference }}</span>, {{ W::time($row->paid_at) }}</p>@endif
                @if ($row->state === 'cancelled')<p class="mt-1 text-gray-700">{{ $c('why') }}: {{ $row->cancel_why }}</p>@endif
                @allowed('admin.complaint.answer')
                    @if ($row->state === 'decided')
                        <form method="POST" action="{{ route('admin.service_compensations.paid', $row->getKey()) }}" class="mt-3 max-w-md space-y-3" novalidate>
                            @csrf
                            <p class="help">{{ $c('by_hand') }}</p>
                            <x-form.select name="comp_from" :label="$c('from')" :options="$c('froms')" required />
                            <x-form.select name="comp_method" :label="$c('method')" :options="$c('methods')" required />
                            <x-form.text name="comp_reference" :label="$c('reference')" maxlength="60" required />
                            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $c('paid') }}</button>
                        </form>
                    @endif
                    @if ($row->state !== 'cancelled')
                        <details class="mt-3" @if ($errors->has('comp_why')) open @endif>
                            <summary class="cursor-pointer font-medium">{{ $c('take_back') }}</summary>
                            <form method="POST" action="{{ route('admin.service_compensations.back', $row->getKey()) }}" class="mt-2 max-w-md space-y-3" novalidate>
                                @csrf
                                @if ($row->state === 'paid')<p class="help">{{ $c('take_back_note') }}</p>@endif
                                <x-form.text name="comp_why" :label="$c('why')" maxlength="300" required />
                                <button type="submit" class="btn-danger">{{ $c('take_back') }}</button>
                            </form>
                        </details>
                    @endif
                @endallowed
            </div>
        @endforeach
        @if ($compWhy === null)
            @allowed('admin.complaint.answer')
                @php $comp = Compensations::limit(Warranty::root($complaint->booking)); @endphp
                <form method="POST" action="{{ route('admin.service_compensations.decide', $complaint->number) }}" class="max-w-md space-y-3" novalidate>
                    @csrf
                    <p class="help">{{ $c('limit', ['limit' => Money::show($comp['limit']), 'bill' => Money::show($comp['bill']), 'percent' => Display::number(rtrim(rtrim(number_format((float) ServiceSettings::get('comp_percent'), 2, '.', ''), '0'), '.')), 'most' => Money::show((int) ServiceSettings::get('comp_max_paisa'))]) }} {{ $c('by_hand') }}</p>
                    <x-form.number name="comp_amount" :label="$c('amount')" required />
                    <x-form.textarea name="comp_reason" :label="$c('reason')" minlength="5" maxlength="500" required />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $c('decide') }}</button>
                </form>
            @endallowed
        @elseif ($compWhy[0] !== 'comp_once')
            <p class="text-sm text-gray-600">{{ __('service_warranty.errors.'.$compWhy[0], $compWhy[1]) }}</p>
        @endif
    </section>
@endif
