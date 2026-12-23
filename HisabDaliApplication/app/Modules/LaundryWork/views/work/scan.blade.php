{{-- M43.03 One tag after the other, typed or read by a scanner; the step stays (/panel/laundry_work/scan?step=). Needs $steps, $step, $mine. Added by hand (batch 27). --}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Modules\LaundryWork\Support\WorkSteps; @endphp
<x-layouts.panel :title="__('laundry_work.scan.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_work.scan.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_work.scan.help') }}</p>
    @include('laundry_work::partials.nav', ['at' => 'scan'])
    <div class="mb-3 flex flex-wrap gap-2" role="group" aria-label="{{ __('laundry_work.fields.step') }}">
        @foreach ([...$steps, WorkSteps::READY] as $one)<a href="{{ route('panel.laundry_work.scan', ['step' => $one]) }}" @if ($one === $step) aria-current="true" @endif class="{{ $one === $step ? 'btn-primary' : 'btn-secondary' }}">{{ __('laundry_work.press.'.$one) }}</a>@endforeach
    </div>
    <form method="POST" action="{{ route('panel.laundry_work.scanned') }}" class="card mb-4 max-w-lg">
        @csrf<input type="hidden" name="step" value="{{ $step }}">
        <x-form.text name="tag" :label="__('laundry_work.fields.tag')" :help="__('laundry_work.scan.tag_help')" maxlength="40" autocomplete="off" autofocus required class="text-lg" />
        @error('work')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary mt-3 w-full sm:w-auto">{{ __('laundry_work.press.'.$step) }}</button>
    </form>
    @if ($mine->isNotEmpty())
        <h2 class="font-semibold">{{ __('laundry_work.scan.mine') }}</h2>
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($mine as $move)<li class="px-3 py-2 sm:px-4"><a href="{{ route('panel.laundry_work.show', $move->order_id) }}" class="hover:underline"><span class="font-medium">{{ $move->tags->take(6)->map(fn ($p) => $p->tagText())->implode(', ') }}@if ($move->tags->count() > 6) …@endif</span> · {{ $move->label() }} <span class="text-gray-600">{{ LaundryWords::time($move->made_at) }}</span></a></li>@endforeach
        </ul>
    @endif
</x-layouts.panel>
