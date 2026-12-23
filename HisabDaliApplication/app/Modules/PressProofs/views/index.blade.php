{{-- M46.03 Proofs that wait for an answer (/panel/press_proofs), or have to be changed. Needs $rows, $tab, $tabs, $late (days), $business. Added by hand (batch 29). --}}
@php use App\Modules\PressProofs\Models\PressProof; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.press.proof.manage'); @endphp
<x-layouts.panel :title="__('press_proofs.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('press_proofs.title') }}</h1>
    @include('press_rates::partials.nav', ['at' => 'proofs'])
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('press_proofs.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.press_proofs.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $one === $tab, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $one !== $tab])>{{ __('press_proofs.tabs.'.$one) }}</a>@endforeach</nav>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('press_proofs.none.'.$tab) }}</p>
    @else<ul class="max-w-3xl space-y-3">@foreach ($rows as $proof)<li class="card !p-4"><a href="{{ route('panel.press_jobs.show', $proof->job_id) }}#proofs" class="font-medium text-emerald-800">{{ $proof->job->name }}</a>
        <p class="text-sm text-gray-600">{{ $proof->job->number() }} · {{ $proof->job->customer_name }} · {{ $proof->label() }}</p>
        <p class="text-sm">{{ __('press_proofs.shown', ['date' => Display::date($proof->shown_on), 'way' => __('press_proofs.ways.'.$proof->way)]) }}@if ($proof->what) · {{ $proof->what }}@endif</p>
        @if ($proof->state === PressProof::WAITING)<p @class(['text-sm', 'font-medium text-red-700' => $proof->waitedDays() >= $late, 'text-gray-600' => $proof->waitedDays() < $late])>{{ $proof->waitedDays() === 0 ? __('press_proofs.today') : __('press_proofs.waited', ['n' => Display::number($proof->waitedDays())]) }}</p>
            @if ($may)<details class="mt-1"><summary class="btn-secondary cursor-pointer">{{ __('press_proofs.write_answer') }}</summary>@include('press_proofs::partials.answer', ['job' => $proof->job])</details>@endif
        @elseif ($proof->answer)<p class="text-sm text-amber-900">{{ $proof->answer }}</p>@endif</li>@endforeach</ul><div class="mt-4">{{ $rows->links() }}</div>@endif
</x-layouts.panel>
