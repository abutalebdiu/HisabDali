{{-- M80.08 Which step of the ladder a reason would start for this person. Needs $ladder (reasons), $step, $mayStep. Goes inside a form that refuses or takes down. Added by hand (batch 20). --}}
@php use App\Modules\AdReview\Support\AdSanctions; @endphp
@if ($ladder->isNotEmpty())
    <div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
        <input type="hidden" name="step" value="{{ $step }}">
        <p>{{ __('ad_review.ladder.about', ['reason' => $ladder->map(fn ($r) => $r->label())->join('", "')]) }}</p>
        <p class="mt-1 font-medium">{{ AdSanctions::stepWords($step) }}</p>
        @if (! $mayStep)<p class="mt-1">{{ __('ad_review.ladder.no_right') }}</p>
        @elseif ($step === AdSanctions::STEPS)
            <label class="mt-2 flex items-start gap-2"><input type="checkbox" name="sure" value="1" class="mt-1 h-4 w-4 rounded border-gray-300"> <span>{{ __('ad_review.ladder.sure') }}</span></label>
            @error('sure')<p class="error">{{ $message }}</p>@enderror
        @endif
    </div>
@endif
