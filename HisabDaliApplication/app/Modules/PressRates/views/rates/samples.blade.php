{{-- M46.02 Names and sizes to start from, without prices. Needs $lists (list => key => row, there). Added by hand (batch 28). --}}
@php use App\Modules\PressRates\Support\PressWords; use App\Support\Display; @endphp
<x-layouts.panel :title="__('press_rates.samples.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_rates.samples.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('press_rates.samples.intro') }}</p>
    @error('samples')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.press_rates.samples.take') }}" class="max-w-3xl space-y-4">
        @csrf
        @foreach ($lists as $list => $samples)
            <fieldset class="card"><legend class="float-left mb-2 w-full font-semibold">{{ __('press_'.$list.'.title') }}</legend>
                <div class="clear-both grid gap-2 sm:grid-cols-2">
                    @foreach ($samples as $key => $sample)
                        @php $row = $sample['row']; $more = match ($list) { 'papers' => __('press_rates.gsm', ['n' => Display::number($row['gsm'])]).', '.PressWords::sheet($row['width'], $row['height']), 'machines' => PressWords::sheet($row['max_width'], $row['max_height']), default => __('press_rates.per.'.$row['basis']) }; @endphp
                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="checkbox" name="{{ $list }}[]" value="{{ $key }}" @checked(! $sample['there'] && ! $errors->any()) @disabled($sample['there']) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> <span>{{ $row['name'] }} <span class="text-sm text-gray-600">({{ $sample['there'] ? __('press_rates.samples.have') : $more }})</span></span></label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('press_rates.samples.take') }}</button><a href="{{ route('panel.press_rates.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
