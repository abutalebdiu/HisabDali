{{-- M61.03 One going out: which sacks, who took them, the rent, the gate pass. Needs $out, $bill, $money, $mayRent, $lefts. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_outs.no', ['n' => Display::number($out->out_no)])">
    <a href="{{ route('panel.cold_outs.index') }}" class="btn-link !px-0">← {{ __('cold_outs.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('cold_outs.no', ['n' => Display::number($out->out_no)]) }}</h1>
    @unless ($out->stands())<p class="card mb-4 text-amber-900" role="note">{{ __('cold_outs.was_undone', ['why' => $out->undone_why]) }}</p>@endunless
    <section class="card mb-4 max-w-2xl">
        <p class="text-lg font-semibold"><a href="{{ route('panel.cold_lots.farmer', $out->party_id) }}" class="underline decoration-gray-300">{{ $out->party?->name }}</a></p>
        <p class="text-sm text-gray-600">{{ Display::date($out->out_on) }} · {{ __('cold_outs.took', ['who' => $out->taken_by ?: __('cold_outs.self')]) }}</p>
        <ul class="mt-3 divide-y divide-gray-100">@foreach ($out->lines as $line)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.cold_lots.show', $line->lot_id) }}" class="underline decoration-gray-300">{{ __('cold_lots.slip_n', ['n' => Display::number($line->lot->slip_no)]) }} · {{ $line->lot->goodsLabel() }}</a><span class="shrink-0 text-right"><span class="font-semibold">{{ __('cold_lots.n_sacks', ['n' => Display::number($line->sacks)]) }}</span><span class="block text-xs text-gray-600">{{ __('cold_lots.left_n', ['n' => Display::number($lefts[(string) $line->lot_id] ?? 0)]) }}</span></span></li>@endforeach</ul>
        @if ($out->note)<p class="mt-2 text-sm">{{ $out->note }}</p>@endif
    </section>
    @if ($mayRent)
        <section class="card mb-4 max-w-2xl text-sm">
            <h2 class="mb-2 text-base font-semibold">{{ __('cold_outs.rent') }}</h2>
            @if ($bill)
                <dl class="grid grid-cols-3 gap-2">@foreach (['billed', 'paid', 'owed'] as $k)<div><dt class="text-gray-600">{{ __('cold_rents.columns.'.$k) }}</dt><dd class="text-lg font-semibold">{{ Money::show($money[$k] ?? 0) }}</dd></div>@endforeach</dl>
                <p class="mt-2">{{ __('cold_outs.memo') }} @if (Access::allows('core.sales.sale.view'))<a href="{{ route('panel.sales.show', $bill->voucher_id) }}" class="underline">{{ $bill->number() }}</a>@else{{ $bill->number() }}@endif</p>
            @else<p class="text-gray-700">{{ __('cold_outs.no_bill') }}</p>@endif
            @if ($out->owed_word)<p class="mt-2 text-amber-900">{{ __('cold_outs.owed_said', ['why' => $out->owed_word]) }}</p>@endif
        </section>
    @endif
    @if ($out->stands())
        <div class="mb-6 flex flex-wrap gap-2"><a href="{{ route('panel.cold_outs.pass', $out) }}" class="btn-primary !py-3" target="_blank" rel="noopener">{{ __('cold_outs.pass.print') }}</a>
            @if (($money['owed'] ?? 0) > 0)@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $out->party_id]) }}" class="btn-secondary !py-3">{{ __('cold_rents.collect') }}</a>@endallowed @endif</div>
        @allowed('agri.rice_mill.storage.manage')
        <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('cold_outs.undo') }}</summary>
            <form method="POST" action="{{ route('panel.cold_outs.destroy', $out) }}" class="mt-3 space-y-3" novalidate>@csrf @method('DELETE')
                <p class="text-sm text-gray-600">{{ __('cold_outs.help.undo') }}</p>
                <x-form.text name="reason" :label="__('cold_lots.fields.reason')" maxlength="200" required />
                <button type="submit" class="btn-danger">{{ __('cold_outs.undo') }}</button></form></details>
        @endallowed
    @endif
</x-layouts.panel>
