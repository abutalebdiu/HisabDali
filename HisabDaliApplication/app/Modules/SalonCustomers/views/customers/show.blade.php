{{--
    M42.06 One customer of a salon (/panel/salon_customers/{party}): what is
    ahead, visits and bills, packages, card, dues, what they usually take,
    notes, "take care" and the yes to SMS. Needs what
    SalonCustomerController::show() gives. Added by hand (batch 26).
--}}
@php
    use App\Modules\Appointments\Support\VisitWords; use App\Modules\Ledger\Support\Money; use App\Modules\SalonCustomers\Models\SalonCustomer; use App\Modules\SalonCustomers\Models\SalonCustomerNote; use App\Modules\SalonReminders\Models\SalonReminder; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $day = fn ($d) => Display::date($d instanceof \DateTimeInterface ? CarbonImmutable::instance($d)->timezone('Asia/Dhaka') : CarbonImmutable::parse($d));
    $date = fn (string $d) => Display::date(CarbonImmutable::parse($d));
    // The new booking starts with what they usually take.
    $wish = $about?->usual_service_id ?? ($mostly['service']['id'] ?? null);
    $again = $wish ? array_filter(['service_id' => $wish, 'staff_id' => $about?->usual_staff_id]) : null;
    $seesPackages = Route::has('panel.salon_packages.show') && Access::allows('service.salon.package.view');
    $seesParty = Access::allows('core.party.party.view');
@endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.salon_customers.index') }}" class="btn-link !px-0 text-sm">← {{ __('salon_customers.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
            <p class="text-sm text-gray-600">{{ $sums['last_day'] ? __('salon_customers.last_seen', ['day' => $date($sums['last_day'])]) : __('salon_customers.never') }}@if ($sums['visits'] > 0) · {{ __('salon_customers.visits_count', ['n' => Display::number($sums['visits'])]) }}@if ($money) · {{ __('salon_customers.spent', ['sum' => Money::show($sums['paisa'])]) }}@endif @endif</p>
            @if ($due)<p class="text-sm font-medium {{ $due > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ __($due > 0 ? 'salon_customers.due' : 'salon_customers.advance', ['sum' => Money::show(abs($due))]) }}@if ($seesParty) · <a href="{{ route('panel.parties.show', $party) }}" class="underline">{{ __('salon_customers.dues_link') }}</a>@endif</p>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($party->mobile && $seesParty)<a href="tel:{{ $party->mobile }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('salon_customers.call') }}</a>
            @elseif (! $party->mobile)<span class="py-2 text-sm text-gray-500">{{ __('salon_customers.no_mobile') }}</span>@endif
            @if (Route::has('panel.appointments.create') && Access::allows('service.salon.appointment.manage'))<a href="{{ route('panel.appointments.create', ['party' => $party->getKey()] + ($again ? ['lines' => [$again]] : [])) }}" class="btn-primary">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-4 w-4']) {{ __('salon_customers.book') }}</a>@endif
            @if ($seesParty)<a href="{{ route('panel.parties.show', $party) }}" class="btn-link">{{ __('salon_customers.party') }}</a>@endif
        </div>
    </div>

    @if ($manage && $about?->care)
        <p class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"><strong>{{ __('salon_customers.care.title') }}:</strong> <span class="whitespace-pre-line">{{ $about->care }}</span></p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($ahead->isNotEmpty())
                <section class="card" aria-labelledby="ahead-title"><h2 id="ahead-title" class="font-semibold">{{ __('salon_customers.ahead') }}</h2>
                    <ul class="mt-2 divide-y divide-gray-100">@foreach ($ahead as $visit)<li class="py-2 text-sm"><span class="font-medium">{{ $date($visit->dayText()) }}, {{ VisitWords::time($visit->starts_at) }}</span> · {{ VisitWords::lines($visit) }} · {{ VisitWords::state($visit->state) }}</li>@endforeach</ul></section>
            @endif

            <section class="card" aria-labelledby="past-title"><h2 id="past-title" class="font-semibold">{{ __('salon_customers.past') }}</h2>
                @if ($past->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('salon_customers.past_none') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100">
                        @foreach ($past as $one)
                            <li class="py-3 text-sm">
                                @if ($one['bill'])
                                    <div class="flex items-start justify-between gap-2"><p class="font-medium">{{ $date($one['day']) }} @if ($money && Route::has('panel.salon_bills.show'))<a href="{{ route('panel.salon_bills.show', $one['bill']) }}" class="font-normal text-emerald-700 underline">{{ $one['bill']->number() }}</a>@endif</p>@if ($money)<p class="shrink-0 font-medium">{{ Money::show((int) $one['bill']->total_paisa) }}</p>@endif</div>
                                    <ul class="mt-1 space-y-0.5 text-gray-700">
                                        @foreach ($one['bill']->lines as $line)
                                            <li class="flex justify-between gap-2"><span>@if (! $line->isService())<span class="text-gray-500">{{ __('salon_customers.goods') }}:</span> @endif{{ $line->name }}@if ((float) $line->qty !== 1.0) × {{ Display::quantity($line->qty) }}@endif @if ($line->staff)<span class="text-gray-500">{{ __('salon_customers.by_staff', ['name' => $line->staff->name]) }}</span>@endif @if ($line->package_id)<span class="text-gray-500">({{ __('salon_customers.from_package') }})</span>@endif</span>@if ($money)<span class="shrink-0 text-gray-600">{{ Money::show((int) $line->net_paisa) }}</span>@endif</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p class="font-medium">{{ $date($one['day']) }} <span class="font-normal text-gray-500">{{ VisitWords::state($one['visit']->state) }}@if ($one['visit']->state === 'completed') · {{ __('salon_customers.no_bill') }}@endif</span></p>
                                    <p class="mt-1 text-gray-700">{{ VisitWords::lines($one['visit']) }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($sums['visits'] > $past->count())<p class="mt-2 text-xs text-gray-500">{{ __('salon_customers.past_more', ['n' => Display::number($past->count())]) }}</p>@endif
                @endif
            </section>

            <section id="notes" class="card" aria-labelledby="notes-title"><h2 id="notes-title" class="font-semibold">{{ __('salon_customers.notes.title') }}</h2>
                @if ($notes->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('salon_customers.notes.none') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100">
                        @foreach ($notes as $note)
                            <li class="flex items-start justify-between gap-3 py-2 text-sm"><div class="min-w-0"><p><span class="text-gray-500">{{ __('salon_customers.notes.kinds.'.$note->kind) }}:</span> {{ $note->body }}</p><p class="text-xs text-gray-500">{{ __('salon_customers.notes.by', ['day' => $day($note->day), 'name' => $note->writer?->name ?? '–']) }}</p></div>
                                @if ($manage)<form method="POST" action="{{ route('panel.salon_customers.notes.destroy', [$party, $note]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-rose-700">{{ __('ui.delete') }}</button></form>@endif</li>
                        @endforeach
                    </ul>
                @endif
                @if ($manage)
                    <form method="POST" action="{{ route('panel.salon_customers.notes.store', $party) }}" class="mt-3 space-y-3 border-t border-gray-100 pt-3" novalidate>
                        @csrf
                        <p class="text-xs text-gray-500">{{ __('salon_customers.notes.help') }}</p>
                        <x-form.select name="kind" :label="__('salon_customers.fields.kind')" :options="__('salon_customers.notes.kinds')" value="colour" required />
                        <x-form.textarea name="body" :label="__('salon_customers.fields.body')" maxlength="300" required />
                        <button type="submit" class="btn-primary">{{ __('salon_customers.notes.add') }}</button>
                    </form>
                @endif
            </section>
        </div>

        <div class="space-y-4">
            <section id="usual" class="card" aria-labelledby="usual-title"><h2 id="usual-title" class="font-semibold">{{ __('salon_customers.usual.title') }}</h2>
                @if ($manage)
                    <form method="POST" action="{{ route('panel.salon_customers.usual', $party) }}" class="mt-2 space-y-3" novalidate>
                        @csrf @method('PUT')
                        @php $options = fn ($list, $kept) => ['' => __('salon_customers.usual.none')] + $list->mapWithKeys(fn ($r) => [$r->getKey() => method_exists($r, 'label') ? $r->label() : $r->name])->all() + ($kept ? [$kept->getKey() => method_exists($kept, 'label') ? $kept->label() : $kept->name] : []); @endphp
                        <x-form.select name="usual_service_id" :label="__('salon_customers.usual.service')" :options="$options($services, $about?->usualService)" :value="$about?->usual_service_id" :help="$mostly['service'] ? __('salon_customers.usual.mostly', ['name' => $mostly['service']['name'], 'n' => Display::number($mostly['service']['times'])]) : null" />
                        <x-form.select name="usual_staff_id" :label="__('salon_customers.usual.staff')" :options="$options($staff, $about?->usualStaff)" :value="$about?->usual_staff_id" :help="$mostly['staff'] ? __('salon_customers.usual.mostly', ['name' => $mostly['staff']['name'], 'n' => Display::number($mostly['staff']['times'])]) : null" />
                        <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
                    </form>
                @else
                    <dl class="mt-2 text-sm"><dt class="text-gray-500">{{ __('salon_customers.usual.service') }}</dt><dd>{{ $about?->usualService?->label() ?? __('salon_customers.usual.none') }}</dd><dt class="mt-2 text-gray-500">{{ __('salon_customers.usual.staff') }}</dt><dd>{{ $about?->usualStaff?->name ?? __('salon_customers.usual.none') }}</dd></dl>
                @endif
            </section>

            @if ($packages->isNotEmpty() || $card)
                <section class="card" aria-labelledby="packages-title"><h2 id="packages-title" class="font-semibold">{{ __('salon_customers.packages') }}</h2>
                    <ul class="mt-2 space-y-2 text-sm">
                        @foreach ($packages as $package)@php $name = app()->getLocale() === 'en' && $package->name_en ? $package->name_en : $package->name; @endphp<li><p class="font-medium">@if ($seesPackages)<a href="{{ route('panel.salon_packages.show', $package->id) }}" class="text-emerald-700 underline">{{ $name }}</a>@else{{ $name }}@endif</p><p class="text-gray-600">{{ __('salon_customers.package_left', ['n' => Display::number($package->uses_left)]) }} · {{ $package->ends_on ? __('salon_customers.until', ['day' => $date($package->ends_on)]) : __('salon_customers.no_end') }}</p></li>@endforeach
                        @if ($card)<li><p class="font-medium">@if ($seesPackages)<a href="{{ route('panel.salon_packages.cards.show', $card->id) }}" class="text-emerald-700 underline">{{ __('salon_customers.card', ['number' => Display::digits($card->number)]) }}</a>@else{{ __('salon_customers.card', ['number' => Display::digits($card->number)]) }}@endif</p>@if ($card->ends_on)<p class="text-gray-600">{{ __('salon_customers.until', ['day' => $date($card->ends_on)]) }}</p>@endif</li>@endif
                    </ul></section>
            @endif

            <section id="sms" class="card" aria-labelledby="sms-title"><h2 id="sms-title" class="font-semibold">{{ __('salon_customers.sms.title') }}</h2>
                @if ($party->sms_opt_out)<p class="mt-2 text-sm text-rose-700">{{ __('salon_customers.sms.opted_out') }}</p>
                @elseif ($about?->agreesToSms())<p class="mt-2 text-sm">{{ __('salon_customers.sms.yes', ['day' => $day($about->sms_agreed_at), 'how' => __('salon_customers.sms.how.'.$about->sms_how), 'name' => $about->smsBy?->name ?? '–']) }}</p>
                @else<p class="mt-2 text-sm text-gray-600">{{ $about?->sms_ended_at ? __('salon_customers.sms.ended', ['day' => $day($about->sms_ended_at)]) : __('salon_customers.sms.not_asked') }}</p>@endif
                @if ($manage)
                    @if ($about?->agreesToSms())<form method="POST" action="{{ route('panel.salon_customers.sms_end', $party) }}" class="mt-3">@csrf @method('DELETE')<button type="submit" class="btn-secondary">{{ __('salon_customers.sms.stop') }}</button></form>
                    @elseif (! $party->sms_opt_out)
                        <form method="POST" action="{{ route('panel.salon_customers.sms', $party) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <p class="text-xs text-gray-500">{{ __('salon_customers.sms.help') }}</p>
                            <x-form.select name="sms_how" :label="__('salon_customers.fields.sms_how')" :options="['' => '–'] + __('salon_customers.sms.how')" required />
                            <button type="submit" class="btn-secondary">{{ __('salon_customers.sms.save') }}</button></form>
                    @endif
                @endif
                @if ($told->isNotEmpty())
                    <h3 class="mt-4 text-sm font-medium text-gray-700">{{ __('salon_customers.told.title') }}</h3>
                    <ul class="mt-1 space-y-1 text-xs text-gray-600">@foreach ($told as $row)<li>{{ $day($row->day) }}: {{ __('salon_reminders.kinds.'.$row->kind) }}, {{ __('salon_reminders.states.'.$row->state) }}</li>@endforeach</ul>
                @endif
            </section>

            @if ($manage)
                <section id="care" class="card" aria-labelledby="care-title"><h2 id="care-title" class="font-semibold">{{ __('salon_customers.care.title') }}</h2>
                    <p class="mt-1 text-xs text-gray-600">{{ __('salon_customers.care.why') }}</p>
                    <p class="mt-1 text-xs text-gray-600">{{ __('salon_customers.care.who') }}</p>
                    @if ($about?->care)<p class="mt-2 text-xs text-gray-500">{{ __('salon_customers.care.written', ['day' => $day($about->care_at), 'name' => $about->careBy?->name ?? '–']) }}</p>@endif
                    <form method="POST" action="{{ route('panel.salon_customers.care', $party) }}" class="mt-3 space-y-2">
                        @csrf @method('PUT')
                        <x-form.textarea name="care_text" :label="__('salon_customers.fields.care_text')" :value="$about?->care" maxlength="500" autocomplete="off" required />
                        <x-form.checkbox name="care_wanted" :label="__('salon_customers.care.wanted')" required />
                        <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
                    </form>
                    @if ($about?->care)<form method="POST" action="{{ route('panel.salon_customers.care_drop', $party) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('salon_customers.care.drop') }}</button></form>@endif
                </section>
                @if ($about || $notes->isNotEmpty())
                    <section class="card"><p class="text-xs text-gray-600">{{ __('salon_customers.notes.forget_help') }}</p>
                        <form method="POST" action="{{ route('panel.salon_customers.forget', $party) }}" class="mt-2" onsubmit="return confirm(this.dataset.sure)" data-sure="{{ __('salon_customers.notes.forget_sure') }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('salon_customers.notes.forget') }}</button></form></section>
                @endif
            @endif
        </div>
    </div>
</x-layouts.panel>
