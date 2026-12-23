{{-- M27.04 One question for the farmer (/panel/farm_cases/{id}). Needs $case, $messages (no notes), $entries, $formKey. Added by hand (batch 25). --}}
@php use App\Modules\FarmCases\Models\FarmCase; use App\Modules\FarmCases\Support\CaseSettings; use App\Support\Display; $state = $case->state; $say = $state === FarmCase::ANSWERED || ($state === FarmCase::CLOSED && $case->helped === null); @endphp
<x-layouts.panel :title="$case->number">
    <a href="{{ route('panel.farm_cases.index') }}" class="btn-link !px-0">← {{ __('farm_cases.title') }}</a>
    <div class="mb-3 flex flex-wrap items-center gap-2"><h1 class="text-xl font-semibold sm:text-2xl">{{ $case->crop?->label() }}@if ($case->operation), {{ $case->operation->title }}@endif</h1>@include('farm_cases::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        @if ($case->see_somebody)<div class="rounded-xl border-2 border-rose-500 bg-rose-50 p-4 text-rose-950" role="note"><p class="font-bold">{{ __('farm_cases.see_somebody') }}</p><p class="text-sm">{{ __('farm_cases.see_somebody_text') }}</p></div>@endif
        <section class="card !p-4">@include('farm_cases::partials.facts')<p class="mt-2 font-mono text-xs text-gray-500">{{ $case->number }}</p></section>
        @include('farm_cases::partials.messages', ['viewer' => 'farm', 'photoRoute' => 'panel.farm_cases.photo'])
        @if ($case->photos_gone_at)<p class="help">{{ __('farm_cases.photos_gone') }}</p>@endif

        @if (in_array($state, [FarmCase::SENT, FarmCase::TAKEN], true))
            <p class="card text-sm" role="status">{{ __('farm_cases.wait.'.($case->isLate() ? 'late' : $state), ['time' => Display::digits($case->due_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) }}</p>
        @endif

        @allowed('agri.advice.case.create')
            @if ($say)
                <section class="card space-y-3">
                    <h2 class="font-semibold">{{ __('farm_cases.did_it_help') }}</h2>
                    <form method="POST" action="{{ route('panel.farm_cases.close', $case) }}" class="flex flex-wrap gap-2">
                        @csrf
                        @foreach (FarmCase::HELPED as $helped)<button type="submit" name="helped" value="{{ $helped }}" @class(['btn-primary' => $helped === 'yes', 'btn-secondary' => $helped !== 'yes'])>{{ __('farm_cases.helped.'.$helped) }}</button>@endforeach
                    </form>
                    @if ($state === FarmCase::ANSWERED)<p class="help">{{ __('farm_cases.close_help') }}</p>@endif
                </section>
            @endif
            @if (! $case->hasEnded())
                <form method="POST" action="{{ route('panel.farm_cases.reply', $case) }}" enctype="multipart/form-data" class="card space-y-4" novalidate>
                    @csrf
                    <input type="hidden" name="form_key" value="{{ $formKey }}">
                    <x-form.textarea name="body" :label="__('farm_cases.write.'.($state === FarmCase::ASKED_BACK ? 'back' : 'more'))" :maxlength="((array) CaseSettings::get('question'))[1]" />
                    @include('crop_photos::partials.pictures', ['most' => (int) CaseSettings::get('photos'), 'required' => false])
                    <button type="submit" class="{{ $state === FarmCase::ASKED_BACK ? 'btn-primary' : 'btn-secondary' }}">{{ __('farm_cases.send') }}</button>
                </form>
            @endif
            @if ($state === FarmCase::CLOSED && $case->outcome === null)
                <form method="POST" action="{{ route('panel.farm_cases.outcome', $case) }}" class="card space-y-3" novalidate>
                    @csrf
                    <x-form.textarea name="outcome" :label="__('farm_cases.fields.outcome')" :help="__('farm_cases.outcome_help')" :maxlength="(int) CaseSettings::get('outcome_max')" />
                    <button type="submit" class="btn-secondary">{{ __('farm_cases.save_outcome') }}</button>
                </form>
            @endif
            @if ($case->isOpen())
                <details class="text-sm"><summary class="cursor-pointer text-red-700">{{ __('farm_cases.withdraw') }}</summary>
                    <form method="POST" action="{{ route('panel.farm_cases.withdraw', $case) }}" class="mt-2 space-y-2">@csrf<p>{{ __('farm_cases.withdraw_help') }}</p><button type="submit" class="btn-secondary text-red-700">{{ __('farm_cases.withdraw') }}</button></form>
                </details>
            @endif
        @endallowed
        @include('farm_cases::partials.end')
    </div>
</x-layouts.panel>
