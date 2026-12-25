{{-- M56.02 A paper was renewed: the new last day, a new picture, the old one kept or not. Needs $p (Papers::seen), $myPaper, $has (a picture is there). Added by hand (batch 34). --}}
@php use App\Modules\MyPapers\Support\Papers; use App\Support\Display; use App\Support\TickBox; @endphp
<x-layouts.panel :title="__('my_papers.renew.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.my_papers.show', $myPaper) }}" class="btn-link !px-0">← {{ Papers::title($p) }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('my_papers.renew.title') }}</h1>
    @if ($myPaper->expires_on)<p class="mb-4 text-sm text-gray-600">{{ __('my_papers.renew.old_day', ['day' => Display::date($myPaper->expires_on)]) }}</p>@endif
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.my_papers.renew.store', $myPaper) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="expires_on" :label="__('my_papers.renew.new_day')" :value="null" />
            <label class="flex min-h-12 items-center gap-2 sm:mt-6"><input type="checkbox" name="no_end" value="1" class="h-5 w-5 rounded border-gray-300" @checked(old('no_end'))> {{ __('my_papers.form.no_end') }}</label></div>
        <div>@include('my_papers::partials.pictures')</div>
        @if ($has)<label class="flex items-start gap-2">{{ TickBox::mark('keep_old') }}<input type="checkbox" name="keep_old" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300" @checked(TickBox::on('keep_old', true))> <span>{{ __('my_papers.renew.keep_old') }}<span class="help block">{{ __('my_papers.renew.keep_help') }}</span></span></label>@endif
        <details @if ($errors->has('number')) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('my_papers.renew.new_number') }}</summary><div class="mt-2">@include('my_papers::partials.number')</div></details>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
