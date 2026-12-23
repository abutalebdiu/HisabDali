{{-- How a question ended. Needs $case. Added by hand (batch 25). --}}
@if ($case->hasEnded())
    <section class="card !p-4 text-sm">
        <p>{{ __('farm_cases.ended.'.($case->state === 'withdrawn' ? 'withdrawn' : $case->closed_by), ['date' => App\Support\Display::date($case->closed_at->copy()->timezone('Asia/Dhaka'))]) }}</p>
        @if ($case->helped)<p>{{ __('farm_cases.did_it_help') }} <span class="font-semibold">{{ __('farm_cases.helped.'.$case->helped) }}</span></p>@endif
        @if ($case->outcome)<p class="mt-1"><span class="font-semibold">{{ __('farm_cases.fields.outcome') }}</span> <span class="whitespace-pre-line break-words">{{ $case->outcome }}</span></p>@endif
    </section>
@endif
