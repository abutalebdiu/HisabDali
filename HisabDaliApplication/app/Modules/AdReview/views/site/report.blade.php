{{-- M80.08 Report an ad (/ads/{slug}/report). Needs $ad, $mine, $told. Added by hand (batch 20). --}}
<x-layouts.market :title="__('ad_review.report.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('ads.show', $ad->slug) }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('ad_review.report.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('ad_review.report.title') }}</h1>
        <p class="mt-1 break-words font-medium text-gray-800">{{ $ad->shownTitle() }} <span class="font-mono text-sm text-gray-500">{{ $ad->number }}</span></p>
        @if ($mine)
            <p class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900" role="status">{{ __('ad_review.report.mine') }}</p>
        @elseif ($told)
            <p class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-emerald-900" role="status">{{ __('ad_review.report.'.($told->state === 'open' ? 'told' : 'told_closed')) }}</p>
        @else
            <p class="mt-1 text-gray-600">{{ __('ad_review.report.intro') }}</p>
            <form method="POST" action="{{ route('ads.report.store', $ad->slug) }}" class="mt-5 space-y-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                <fieldset>
                    <legend class="font-semibold text-gray-900">{{ __('ad_review.report.reason') }}</legend>
                    @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <div class="mt-2 space-y-1">
                        @foreach (__('ad_review.report.reasons') as $key => $label)
                            <label class="flex min-h-10 items-center gap-3 text-gray-800"><input type="radio" name="reason" value="{{ $key }}" class="h-4 w-4" @checked(old('reason') === $key)> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <x-form.textarea name="note" :label="__('ad_review.report.note')" maxlength="500" :help="__('ad_review.report.note_help')" />
                <button type="submit" class="btn-primary h-12 justify-center px-8">{{ __('ad_review.report.send') }}</button>
            </form>
            <p class="mt-4 text-sm text-gray-600">{{ __('ad_review.report.money_lost') }}</p>
        @endif
    </div>
</x-layouts.market>
