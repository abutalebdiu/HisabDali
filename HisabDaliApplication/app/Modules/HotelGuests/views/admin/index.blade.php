{{-- M69.03 /admin/hotel_papers: the switch for identity papers of hotel guests, with the lawyer's opinion behind it. Needs what HotelPaperGateController::index gives. Added by hand (batch 41). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('hotel_papers.'.$k, $v); $f = fn (string $k) => __('hotel_papers.fields.'.$k); @endphp
<x-layouts.admin :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-2 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('sources') }}</p>
    <section class="card max-w-3xl text-sm">
        <h2 class="mb-2 text-base font-semibold">{{ $w('now') }} <span @class(['ml-1 inline-block rounded-full px-2 py-0.5 text-xs font-normal', 'bg-emerald-50 text-emerald-800' => $gate, 'bg-gray-100 text-gray-700' => ! $gate])>{{ $w($gate ? 'state.open' : 'state.shut') }}</span></h2>
        @error('gate')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($gate)@include('hotel_guests::admin._gate', ['row' => $gate])@else<p class="text-gray-700">{{ $w('none') }}</p>@endif
        <p class="mt-2 text-gray-700">{{ $w('kept', ['n' => Display::number($kept)]) }}</p>
        @if ($may)
            <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['lawyer', 'opinion_on', 'words', 'keep_days', 'gate'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w($gate ? 'form_new' : 'form') }}</summary>
                <form method="POST" action="{{ route('admin.hotel_papers.open') }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.text name="lawyer" :label="$f('lawyer')" maxlength="150" required />
                    <x-form.date name="opinion_on" :label="$f('opinion_on')" :max="$today" required />
                    <x-form.textarea name="words" :label="$f('words')" :help="$w('help.words')" maxlength="2000" rows="4" required />
                    <x-form.text name="keep_days" :label="$f('keep_days')" :help="$w('help.keep_days')" inputmode="numeric" maxlength="6" required />
                    <x-form.checkbox name="pictures" :label="$f('pictures')" :help="$w('help.pictures')" />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('button') }}</button></form></details>
            @if ($gate)
                <details class="mt-3 border-t border-gray-100 pt-3" @error('reason') open @enderror><summary class="cursor-pointer text-red-700">{{ $w('shut.title') }}</summary>
                    <form method="POST" action="{{ route('admin.hotel_papers.shut', $gate) }}" class="mt-3 space-y-3" novalidate>@csrf
                        <p class="text-gray-700">{{ $w('shut.help') }}</p><x-form.text name="reason" :label="$f('reason')" maxlength="500" required />
                        <button type="submit" class="btn-danger">{{ $w('shut.button') }}</button></form></details>
            @endif
        @endif
        @if ($past->isNotEmpty())<details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer">{{ $w('history') }}</summary><ul class="mt-2 divide-y divide-gray-100">@foreach ($past as $row)<li class="py-2">@include('hotel_guests::admin._gate')</li>@endforeach</ul></details>@endif
    </section>
</x-layouts.admin>
