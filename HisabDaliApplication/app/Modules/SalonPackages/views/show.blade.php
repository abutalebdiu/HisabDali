{{-- M42.03 One package of a customer: left, used, longer, given back, taken as income. Needs $package, $uses, $events, $proposal, $due, $accounts, $cash. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use App\Modules\SalonPackages\Models\SalonPackage;
    $worth = $package->leftPaisa(); $open = $package->state === SalonPackage::RUNNING;
    $undo = $events->first(fn ($e) => $e->undone_at === null && in_array($e->kind, ['back', 'income'], true));
    $off = min($due, $proposal);
@endphp
<x-layouts.panel :title="$package->label()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_packages.index') }}" class="btn-link !px-0">← {{ __('salon_packages.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $package->label() }}</h1><p class="text-gray-700">{{ $package->party->name }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.salon_packages.print', $package) }}" class="btn-secondary">{{ __('salon_packages.print') }}</a>
            @if ($package->usable())@allowed('service.salon.bill.create')<a href="{{ route('panel.salon_bills.create', ['party' => $package->party_id]) }}" class="btn-primary">{{ __('salon_bills.new') }}</a>@endallowed @endif
        </div>
    </div>

    <section class="card mb-4">
        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-600">{{ __('salon_packages.price') }}</dt><dd class="font-semibold">{{ Money::show($package->price_paisa) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('salon_packages.left_worth') }}</dt><dd class="font-semibold">{{ Money::show($worth) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('salon_packages.sold_on') }}</dt><dd>{{ Display::date($package->sold_on) }}</dd></div>
            <div><dt class="text-gray-600">{{ __('salon_packages.ends_on') }}</dt><dd>{{ $package->ends_on === null ? __('salon_packages.no_end') : Display::date($package->ends_on) }} <span class="block text-xs text-gray-600">{{ $package->stateLabel() }}</span></dd></div>
        </dl>
        <ul class="mt-3 divide-y divide-gray-100 border-t border-gray-100">
            @foreach ($package->lines as $line)
                <li class="flex justify-between gap-3 py-2"><span>{{ $line->service->label() }}</span><span class="text-right"><span class="font-medium">{{ __('salon_packages.left', ['left' => Display::number($package->state === SalonPackage::REVERSED ? 0 : $line->left()), 'uses' => Display::number($line->uses)]) }}</span><span class="block text-xs text-gray-600">{{ __('salon_packages.one_worth', ['sum' => Money::show(intdiv($line->paisa, max(1, $line->uses)))]) }}</span></span></li>
            @endforeach
        </ul>
        @allowed('service.salon.package.manage')@if ($package->voucher && $package->state !== SalonPackage::REVERSED)<p class="mt-2 text-xs text-gray-600"><a href="{{ route('panel.vouchers.show', $package->voucher_id) }}" class="underline">{{ __('salon_packages.sale_undo') }} ({{ Display::digits($package->voucher->number) }})</a></p>@endif @endallowed
    </section>

    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('salon_packages.uses.title') }}</h2>
        @if ($uses->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('salon_packages.uses.none') }}</p>@endif
        <ul class="divide-y divide-gray-100">
            @foreach ($uses as $use)
                <li class="flex justify-between gap-3 py-2 text-sm"><span>{{ Display::date($use->day) }} · {{ $use->line->service->label() }}@if ($use->billLine?->staff) · {{ $use->billLine->staff->name }}@endif
                    @if ($use->undone_at)<span class="block text-xs text-gray-600">{{ __($use->return_voucher_id ? 'salon_packages.uses.returned' : 'salon_packages.uses.undone') }}</span>@endif</span>
                    <span class="shrink-0 text-right">{{ Money::show($use->paisa) }}@if ($use->billLine?->bill)@allowed('service.salon.bill.view')<a href="{{ route('panel.salon_bills.show', $use->billLine->salon_bill_id) }}" class="block text-xs text-emerald-800 underline">{{ Display::digits($use->billLine->bill->number()) }}</a>@endallowed @endif</span></li>
            @endforeach
        </ul>
    </section>
    @include('salon_packages::partials.events')

    @allowed('service.salon.package.manage')
        @if ($open)
            @if ($package->ends_on !== null)
                <details class="card mb-4" @if ($package->isOver() || $errors->has('ends_on')) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_packages.longer.title') }}</summary>
                    <form method="POST" action="{{ route('panel.salon_packages.longer', $package) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                        <x-form.date name="ends_on" :label="__('salon_packages.longer.date')" required />
                        <x-form.text name="reason" id="longer_reason" :label="__('salon_packages.reason')" maxlength="200" />
                        <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('salon_packages.longer.save') }}</button></div>
                    </form>
                </details>
            @endif
            <details class="card mb-4" @if ($errors->hasAny(['back', 'off_due', 'account_id'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_packages.back.title') }}</summary>
                <p class="mt-2 text-sm text-gray-600">{{ __('salon_packages.back.help', ['worth' => Money::show($worth), 'proposal' => Money::show($proposal)]) }}</p>
                @include('salon_packages::partials.give_back', ['action' => route('panel.salon_packages.back', $package), 'back' => Money::toTaka($proposal - $off), 'offDue' => Money::toTaka($off), 'button' => __('salon_packages.back.save')])
            </details>
            @if ($package->isOver())
                <details class="card mb-4"><summary class="cursor-pointer font-semibold">{{ __('salon_packages.income.title') }}</summary>
                    <p class="mt-2 text-sm text-gray-600">{{ __('salon_packages.income.help', ['worth' => Money::show($worth)]) }}</p>
                    <form method="POST" action="{{ route('panel.salon_packages.income', $package) }}" class="mt-3 grid gap-3" novalidate>@csrf
                        <x-form.text name="reason" id="income_reason" :label="__('salon_packages.reason')" maxlength="200" />
                        <div><button type="submit" class="btn-secondary">{{ __('salon_packages.income.save') }}</button></div>
                    </form>
                </details>
            @endif
        @elseif ($undo)
            @include('salon_packages::partials.undo', ['action' => route('panel.salon_packages.undo', $package), 'help' => __('salon_packages.undo.help')])
        @endif
    @endallowed
</x-layouts.panel>
