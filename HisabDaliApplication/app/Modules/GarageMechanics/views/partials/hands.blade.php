{{--
    M84.04 "কে কী কাজ করছেন" on the page of a job card and of its bill: who does the whole job, and each line of labour with who did it. Names
    only, never a sum. Needs $job (GarageJob). Optional: $closed (true: nothing is written any more). It has
    forms of its own, so it never stands inside one; inside a form include partials.hands_of (names of one line). Added by hand (batch 47).
--}}
@php
    use App\Modules\GarageMechanics\Support\Hands; use App\Modules\GarageMechanics\Support\Mechanics; use App\Modules\GarageMechanics\Support\MechanicSettings; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $hBusiness = CurrentBusiness::get();
    $hLines = \App\Modules\GarageJobs\Models\GarageJobLine::query()->where('job_id', $job->getKey())->where('kind', 'labour')->where('state', '!=', 'dropped')->orderBy('position')->orderBy('id')->get();
    $hWho = Hands::of($hLines->map(fn ($l) => (string) $l->getKey())->all());
    $hLead = Hands::leads([(string) $job->getKey()])[(string) $job->getKey()] ?? null;
    $hNames = Mechanics::options($hBusiness);
    $hMay = ! ($closed ?? false) && collect(['service.garage.job.record', 'service.garage.bill.record', 'service.garage.wage.manage'])->contains(fn ($k) => Access::allows($k));
    $hAdd = Access::allows('service.garage.wage.manage');
@endphp
@if ($hNames !== [] || $hWho !== [] || $hAdd)
<section class="card mb-4 max-w-3xl text-sm" id="hands"><h2 class="text-base font-semibold">{{ __('garage_commission.hands.title') }}</h2>
    @foreach (['shares', 'shares.*', 'who', 'who.*', 'mechanic_id'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($hNames === [])<p class="mt-1 text-gray-600">{{ __('garage_commission.hands.no_names') }}@if ($hAdd) <a href="{{ route('panel.garage_mechanics.create') }}" class="underline">{{ __('garage_commission.hands.add') }}</a>@endif</p>
    @elseif ($hMay)
        <form method="POST" action="{{ route('panel.garage_hands.lead', $job->getKey()) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf
            <div class="min-w-0 flex-1 basis-48"><x-form.select name="mechanic_id" id="hands_lead" :label="__('garage_commission.hands.lead')" :options="$hNames + ($hLead ? [$hLead['mechanic_id'] => $hLead['name']] : [])" :value="$hLead['mechanic_id'] ?? null" /></div>
            <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>
    @elseif ($hLead)<p class="mt-1">{{ __('garage_commission.hands.lead') }}: <span class="font-medium">{{ $hLead['name'] }}</span></p>@endif
    @if ($hLines->isNotEmpty() && ($hNames !== [] || $hWho !== []))
        <ul class="mt-2 divide-y divide-gray-100">@foreach ($hLines as $l) @php $mine = $hWho[(string) $l->getKey()] ?? []; $own = collect($mine)->where('lead', false)->keyBy('mechanic_id'); @endphp
            <li class="py-2"><div class="flex flex-wrap justify-between gap-3"><span class="min-w-0">{{ $l->name }}</span><span @class(['shrink-0', 'font-medium' => $mine !== [], 'text-gray-500' => $mine === []])>{{ $mine === [] ? __('garage_commission.hands.nobody') : Hands::words($mine) }}</span></div>
                @if ($hMay && $hNames !== [])
                    <details class="mt-1"><summary class="cursor-pointer text-emerald-700">{{ __('garage_commission.hands.change') }}</summary>
                        <form method="POST" action="{{ route('panel.garage_hands.put', $l) }}" class="mt-2 space-y-2" novalidate>@csrf
                            @foreach ($hNames + $own->mapWithKeys(fn ($h, $id) => [$id => $h['name']])->all() as $id => $name)
                                <div class="flex items-center gap-3"><label class="flex min-h-11 min-w-0 flex-1 items-center gap-2"><input type="checkbox" name="who[]" value="{{ $id }}" class="h-5 w-5 text-emerald-600" @checked($own->has($id))> {{ $name }}</label>
                                    <label class="flex items-center gap-2 text-gray-600">{{ __('garage_commission.fields.share') }} <input type="text" inputmode="numeric" name="shares[{{ $id }}]" value="{{ $own->has($id) ? Display::digits((string) $own[$id]['share']) : '' }}" class="input !w-16" autocomplete="off" aria-label="{{ __('garage_commission.fields.share') }}: {{ $name }}"></label></div>
                            @endforeach
                            <p class="help">{{ __('garage_commission.hands.share_help') }}@if ($hLead) {{ __('garage_commission.hands.empty_help', ['name' => $hLead['name']]) }}@endif</p>
                            <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
                @endif</li>
        @endforeach</ul>
    @endif
</section>
@endif
