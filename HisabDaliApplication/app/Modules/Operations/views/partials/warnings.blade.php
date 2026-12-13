{{--
    Checks that need a "yes" before saving (MSG-M41.02-06, MSG-M06.01-03,
    -04, MSG-M06.02-03, -04). The controller sends them back as
    session('warnings'); the tick box ($confirm) saves anyway on the next
    press. Written by hand.
--}}
@php $warningLines = (array) session('warnings', []); @endphp
@if ($warningLines !== [])
    <section class="card !p-4 mb-4 border-amber-300 bg-amber-50" role="alert">
        <h2 class="font-semibold text-amber-900">{{ $title ?? __('crop_cycles.msg.warnings_title') }}</h2>
        <ul class="mt-2 space-y-1 text-sm text-amber-900 list-disc pl-5">
            @foreach ($warningLines as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ul>
        <label class="mt-3 flex items-start gap-2 text-sm font-medium text-amber-900">
            <input type="checkbox" name="{{ $confirm }}" value="1" class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
            <span>{{ $label }}</span>
        </label>
    </section>
@endif
