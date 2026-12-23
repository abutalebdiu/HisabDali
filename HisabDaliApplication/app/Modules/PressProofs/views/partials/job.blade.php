{{-- M46.03 On the page of a job: the proofs that were shown and what the customer said. Needs $job. Added by hand (batch 29). --}}
@php
    use App\Modules\PressProofs\Models\PressProof; use App\Modules\PressProofs\Support\Proofs; use App\Modules\PressRates\Support\PressSettings; use App\Support\Access\{Access, CurrentBusiness}; use App\Support\Display;
    $proofs = Proofs::of($job); $may = Access::allows('service.press.proof.manage') && $job->isOpen(); $wrong = $errors->hasAny(['shown_on', 'way', 'what', 'file_place', 'form_key']);
@endphp
@if ($proofs->isNotEmpty() || $may)
<section class="card mb-4 max-w-3xl" id="proofs"><h2 class="font-semibold">{{ __('press_proofs.title') }}</h2>
    @if ($proofs->isEmpty() && $job->consented())<p class="mt-1 text-sm text-gray-700">{{ __('press_jobs.proof_line', ['who' => $job->proof_by ?? '-', 'date' => $job->proof_on ? Display::date($job->proof_on) : '-']) }}</p>@endif
    @if ($proofs->isNotEmpty())<ul class="mt-1 divide-y divide-gray-100">@foreach ($proofs as $proof)<li class="py-3"><p><strong>{{ $proof->label() }}</strong> · <span @class(['font-medium', 'text-emerald-700' => $proof->state === PressProof::AGREED, 'text-amber-800' => $proof->state !== PressProof::AGREED && $proof->state !== PressProof::WITHDRAWN, 'text-gray-500' => $proof->state === PressProof::WITHDRAWN])>{{ $proof->stateLabel() }}</span></p>
        <p class="text-sm text-gray-700">{{ __('press_proofs.shown', ['date' => Display::date($proof->shown_on), 'way' => __('press_proofs.ways.'.$proof->way)]) }}@if ($proof->what) · {{ $proof->what }}@endif @if ($proof->file_place) · {{ __('press_proofs.fields.file_place') }}: {{ $proof->file_place }}@endif</p>
        @if ($proof->answered_on)<p class="text-sm text-gray-700">{{ implode(' · ', array_filter([Display::date($proof->answered_on), $proof->answer_by, $proof->answer])) }}</p>@endif
        @if ($may && $proof->state === PressProof::WAITING)@include('press_proofs::partials.answer', ['business' => CurrentBusiness::get()->name])@endif
        @if ($may && $proof->state !== PressProof::WITHDRAWN)<details class="mt-2"><summary class="cursor-pointer text-sm text-gray-600">{{ __('press_proofs.withdraw') }}</summary><form method="POST" action="{{ route('panel.press_proofs.withdraw', $proof) }}" class="mt-2 max-w-md space-y-2" novalidate>@csrf<x-form.text name="withdraw_reason" :id="'back_'.$proof->getKey()" :label="__('press_jobs.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('press_proofs.withdraw') }}</button></form></details>@endif
    </li>@endforeach</ul>@endif
    @if ($may)
        <details class="mt-3" @if ($wrong) open @endif><summary class="btn-secondary cursor-pointer">{{ __('press_proofs.add') }}</summary>
            <form method="POST" action="{{ route('panel.press_proofs.store', $job) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $wrong ? old('form_key') : \Illuminate\Support\Str::uuid() }}">
                <x-form.date name="shown_on" :label="__('press_proofs.fields.shown_on')" :value="PressSettings::today()" required /><x-form.select name="way" :label="__('press_proofs.fields.way')" :options="__('press_proofs.ways')" required />
                <x-form.text name="what" :label="__('press_proofs.fields.what')" maxlength="300" :help="__('press_proofs.help.what')" /><x-form.text name="file_place" id="proof_file_place" :label="__('press_proofs.fields.file_place')" :value="$job->file_place" maxlength="200" :help="__('press_proofs.help.file_place')" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('press_proofs.save') }}</button></div></form></details>
    @endif
</section>
@endif
