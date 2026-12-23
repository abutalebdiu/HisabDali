{{-- M46.02 One paper, machine or work after the printing with its rates; what is not written is said. Needs $list, $row. Added by hand (batch 28). --}}
@php
    use App\Modules\PressRates\Support\PressWords; use App\Support\Display;
    $rates = match ($list) {
        'papers' => [[null, PressWords::rate($row->price_paisa, __('press_rates.per.'.$row->price_per))]],
        'machines' => [[__('press_rates.short.plate'), PressWords::rate($row->plate_paisa, __('press_rates.per.plate'))], [__('press_rates.short.run'), PressWords::rate($row->run_paisa, __('press_rates.per.thousand'))], [__('press_rates.short.ink'), PressWords::rate($row->ink_paisa, __('press_rates.per.thousand'))],
            [__('press_rates.short.setup'), $row->setup_sheets === null ? null : __('press_rates.sheets', ['n' => Display::number($row->setup_sheets)])], [__('press_rates.short.waste'), $row->waste_bp === null ? null : Display::number($row->waste_bp / 100).'%']],
        default => [[null, PressWords::rate($row->price_paisa, __('press_rates.per.'.$row->basis))]],
    };
@endphp
<li class="flex items-start justify-between gap-3 px-4 py-3">
    <div class="min-w-0">
        <span class="block font-medium">{{ $row->label() }}</span>
        @if ($list === 'machines')<span class="block text-sm text-gray-600">{{ __('press_rates.machine_line', ['size' => PressWords::sheet($row->max_width, $row->max_height), 'n' => Display::number($row->colours)]) }}</span>@endif
        <span class="block text-sm">@foreach ($rates as [$name, $text])<span class="mr-3 inline-block">@if ($name)<span class="text-gray-600">{{ $name }}:</span> @endif @if ($text === null)<span class="font-medium text-amber-800">{{ __('press_rates.not_written') }}</span>@else{{ $text }}@endif</span>@endforeach</span>
    </div>
    <a href="{{ route('panel.press_'.$list.'.edit', $row) }}" class="btn-link shrink-0 !px-0">{{ __('press_rates.write') }}</a>
</li>
