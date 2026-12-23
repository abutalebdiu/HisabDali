{{--
    M13.19 A sheet of zakat to read: finished, or in progress for somebody who may only look (/panel/zakat/{sheet}). Added by hand (batch 26).
    Needs $sheet, $content, $result, $payments, $given, $whose, $versions, $newest, $sources, $formKey, $mayExport.
--}}
@php
    use App\Modules\Zakat\Support\ZakatSettings;
    use App\Support\Access\Access;
    use App\Support\Display;

    $manage = Access::allows('core.ledger.zakat.manage');
@endphp
<x-layouts.panel :title="__('zakat.title')">
    <a href="{{ route('panel.zakat.index') }}" class="btn-link !px-0 text-sm">← {{ __('zakat.back') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $sheet->isPersonal() ? __('zakat.kinds.personal') : __('zakat.kinds.business', ['name' => $whose]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('zakat.day', ['day' => Display::date($sheet->on_day)]) }} · {{ __('zakat.states.'.$sheet->state) }}@if ($sheet->version_no > 1) · {{ __('zakat.version', ['no' => Display::number($sheet->version_no)]) }}@endif
        @if ($sheet->finished_at)<br>{{ __('zakat.finished_on', ['day' => Display::date($sheet->finished_at->timezone('Asia/Dhaka'))]) }}@endif</p>

    @include('zakat::partials.method', ['checked' => $sheet->isDraft() ? ZakatSettings::checked() : ($content['checked'] ?? null)])
    @include('zakat::partials.result')

    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('panel.zakat.show', [$sheet, 'print' => 1]) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('zakat.print') }}</a>
        @if ($mayExport)<a href="{{ route('panel.zakat.show', [$sheet, 'export' => 'xlsx']) }}" class="btn-secondary">{{ __('zakat.excel') }}</a>@endif
        @if ($manage && $sheet->isFinal() && $newest)<form method="POST" action="{{ route('panel.zakat.reopen', $sheet) }}">@csrf<button type="submit" class="btn-secondary">{{ __('zakat.reopen') }}</button></form>@endif
    </div>
    @if ($manage && $sheet->isFinal() && $newest)<p class="help mb-4">{{ __('zakat.reopen_help') }}</p>@endif

    @include('zakat::partials.giving')
    @include('zakat::partials.lines')

    @if (count($versions) > 1)
        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('zakat.versions') }}</h2>
            <ul class="mt-1 text-sm">@foreach ($versions as $v)@continue($v->is($sheet))<li class="py-1"><a href="{{ route('panel.zakat.show', $v) }}" class="hover:underline">{{ __('zakat.version', ['no' => Display::number($v->version_no)]) }} · {{ __('zakat.states.'.$v->state) }}</a></li>@endforeach</ul>
        </section>
    @endif
</x-layouts.panel>
