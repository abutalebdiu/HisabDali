{{-- M68.05 It goes out: count once more, less may go than was promised. Needs $hire, $today, $key. Added by hand (batch 41). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('gear_hires.give.title')">
    <a href="{{ route('panel.gear_hires.show', $hire) }}" class="btn-link !px-0">← {{ $hire->customer() }}, {{ Display::digits($hire->code()) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('gear_hires.give.title') }}</h1>
    <form method="POST" action="{{ route('panel.gear_hires.give.save', $hire) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        <p class="help">{{ __('gear_hires.give.help') }}</p>@error('counts')<p class="error">{{ $message }}</p>@enderror
        @foreach ($hire->lines as $line)<div class="grid grid-cols-[2fr_1fr] items-center gap-3"><span><span class="font-medium">{{ $line->name }}</span><span class="block text-sm text-gray-600">{{ __('gear_hires.give.promised', ['n' => $line->shown($line->qty)]) }}</span></span><x-form.number :name="'counts['.$line->id.']'" :value="$line->qty" :decimals="0" aria-label="{{ $line->name }}: {{ __('gear_hires.fields.qty') }}" /></div>@endforeach
        <div class="max-w-xs"><x-form.date name="gone_on" :label="__('gear_hires.fields.gone_on')" :value="$today" /></div>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('gear_hires.give.save') }}</button></form>
</x-layouts.panel>
