{{-- Simple step bar: one coloured strip per step, then its number and name. @include('site.auth.partials.stepper', ['steps' => [...], 'current' => 0]) --}}
@php use App\Support\Display; @endphp
<ol class="grid grid-cols-3 gap-2">
    @foreach ($steps as $i => $step)
        <li @if ($i === $current) aria-current="step" @endif>
            <span @class(['block h-1.5 rounded-full', 'bg-emerald-600' => $i <= $current, 'bg-gray-200' => $i > $current])></span>
            <span @class(['mt-2 block text-xs sm:text-sm', 'font-semibold text-emerald-800' => $i === $current, 'text-gray-500' => $i !== $current])>{{ Display::number($i + 1) }}. {{ $step }}</span>
        </li>
    @endforeach
</ol>
