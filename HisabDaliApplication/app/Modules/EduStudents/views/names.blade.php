{{-- M73.01, M74.02 How long names are kept, and whose name goes within a month. Needs $months, $min, $max, $rows, $fees. Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Support\EduSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('edu_students.names.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_students.names.title') }}</h1>
    @include('edu_students::partials.nav', ['at' => 'names'])
    <div class="max-w-3xl space-y-4">
        <form method="POST" action="{{ $to('names.save') }}" class="card space-y-3" novalidate>@csrf @method('PUT')<p class="text-sm text-gray-700">{{ __('edu_students.names.words') }}</p>
            <x-form.number name="wipe_months" :label="__('edu_students.fields.wipe_months')" :value="$months" :decimals="0" :help="__('edu_students.names.limits', ['min' => EduSettings::num($min), 'max' => EduSettings::num($max)])" /><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><p class="help">{{ __('edu_students.names.confirm') }}</p></form>
        <section class="card"><h2 class="font-semibold">{{ __('edu_students.names.next') }}</h2>
            @if ($rows->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('edu_students.names.nobody') }}</p>
            @else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="flex flex-wrap items-start justify-between gap-2 py-2"><a href="{{ $to('show', $r->student) }}" class="btn-link !px-0">{{ $r->student->label() }}</a><span class="text-right text-gray-600">{{ $r->refused ? __('edu_students.names.refused') : __('edu_students.names.on', ['day' => Display::date(\Carbon\CarbonImmutable::parse($r->day))]) }}@if ($r->owed > 0)<span class="block text-amber-800">{{ $fees ? __('edu_students.names.owes_sum', ['sum' => Money::show($r->owed)]) : __('edu_students.names.owes') }}</span>@endif</span></li>@endforeach</ul>@endif</section>
    </div>
</x-layouts.panel>
