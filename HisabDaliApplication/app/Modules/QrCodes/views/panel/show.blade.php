{{-- M35.01, M35.02 One QR code: picture, switches with a live look, figures, off, on and new. Needs $code, $label, $page, $why, $shows, $mayPrivate, $svg, $sum, $days, $consent. Added by hand (batch 18). --}}
@php
    use App\Modules\QrCodes\Models\QrCode; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $may = Access::allows('core.qr.code.update') && $code->isCurrent();
    $most = max(1, max($days));
    $n = Display::number(count($days));
@endphp
<x-layouts.panel :title="__('qr_codes.singular').': '.$label['name']">
    <a href="{{ route('panel.qr_codes.index') }}" class="btn-link !px-0">← {{ __('qr_codes.title') }}</a>
    <div class="mt-2 mb-4">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $label['name'] }}</h1>
        <p class="text-sm text-gray-600">{{ __('qr_codes.kinds.'.$code->kind) }}@if ($label['code'] !== '') · {{ $label['code'] }}@endif @if ($label['url'])· <a href="{{ $label['url'] }}" class="text-emerald-700 hover:underline">{{ __('qr_codes.record') }}</a>@endif</p>
    </div>
    @if ($code->isStopped())
        <p class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-900">{{ __('qr_codes.stopped_text', ['reason' => $code->stopped_reason]) }}</p>
    @elseif (! $code->isCurrent())
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('qr_codes.replaced_text') }} @if ($code->replacement)<a href="{{ route('panel.qr_codes.show', $code->replacement) }}" class="underline">{{ __('qr_codes.replaced_link') }}</a>@endif</p>
    @elseif ($why !== null)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __($code->state === QrCode::OFF ? 'qr_codes.off_text' : 'qr_codes.closed_text') }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <aside class="space-y-4">
            <section class="card text-sm">
                <div @class(['mx-auto max-w-52', 'opacity-30' => $why !== null])>{!! $svg !!}</div>
                <p class="mt-2 text-center font-mono text-lg">{{ $code->numberText() }}</p>
                <p class="text-center text-gray-600">{{ $code->stateLabel() }}</p>
                @if ($why === null)
                    <div class="mt-3 grid gap-2">
                        @allowed('core.qr.code.print')
                            <a href="{{ route('panel.qr_codes.print', ['codes' => [$code->id]]) }}" target="_blank" rel="noopener" class="btn-primary justify-center">{{ __('qr_codes.print.button') }}</a>
                            <a href="{{ route('panel.qr_codes.picture', $code) }}" class="btn-secondary justify-center">{{ __('qr_codes.download') }}</a>
                        @endallowed
                        <a href="{{ $code->url() }}" target="_blank" rel="noopener" class="btn-link text-center">{{ __('qr_codes.see_page') }}</a>
                    </div>
                @endif
            </section>
            @if ($may && ! $code->isStopped())
                <section class="card space-y-3 text-sm">
                    @if ($code->state === QrCode::ON)
                        <form method="POST" action="{{ route('panel.qr_codes.off', $code) }}">@csrf<button class="btn-secondary w-full justify-center">{{ __('qr_codes.actions.off') }}</button><p class="help">{{ __('qr_codes.actions.off_help') }}</p></form>
                    @else
                        <form method="POST" action="{{ route('panel.qr_codes.on', $code) }}">@csrf<button class="btn-primary w-full justify-center">{{ __('qr_codes.actions.on') }}</button></form>
                    @endif
                    <form method="POST" action="{{ route('panel.qr_codes.renew', $code) }}" onsubmit="return confirm(@js(__('qr_codes.actions.renew_confirm')))">@csrf<button class="btn-secondary w-full justify-center">{{ __('qr_codes.actions.renew') }}</button><p class="help">{{ __('qr_codes.actions.renew_help') }}</p></form>
                </section>
            @endif
        </aside>

        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold">{{ __('qr_codes.live.title') }}</h2>
                <p class="help">{{ __('qr_codes.live.help') }}</p>
                <div class="mt-3 grid gap-5 md:grid-cols-2">
                    <div>
                        <form method="POST" action="{{ route('panel.qr_codes.update', $code) }}">
                            @csrf
                            @method('PUT')
                            @include('qr_codes::panel._switches', ['kind' => $code->kind, 'prefix' => 's', 'locked' => ! $may])
                            @if ($may)<button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>@endif
                        </form>
                        @if ($code->shows === null)
                            <p class="help">{{ __('qr_codes.live.as_usual') }}</p>
                        @elseif ($may)
                            <form method="POST" action="{{ route('panel.qr_codes.update', $code) }}" class="mt-2">@csrf @method('PUT')<input type="hidden" name="usual" value="1"><button class="btn-link !px-0">{{ __('qr_codes.live.back_to_usual') }}</button></form>
                        @endif
                    </div>
                    <div class="qrp rounded-2xl bg-gray-100 p-3" id="qr_live">
                        <div class="box">@include('qr_codes::public._facts', ['live' => true])</div>
                    </div>
                </div>
            </section>

            @include('qr_messages::panel._code')

            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('qr_codes.figures.title') }}</h2>
                <dl class="mt-2 flex flex-wrap gap-6"><div><dt class="text-gray-500">{{ __('qr_codes.figures.recent', ['days' => $n]) }}</dt><dd class="text-2xl font-bold">{{ Display::number($sum['recent']) }}</dd></div><div><dt class="text-gray-500">{{ __('qr_codes.figures.all') }}</dt><dd class="text-2xl font-bold">{{ Display::number($sum['all']) }}</dd></div></dl>
                @if ($sum['recent'] > 0)
                    <ol class="mt-3 flex h-24 items-end gap-0.5" aria-label="{{ __('qr_codes.figures.recent', ['days' => $n]) }}">
                        @foreach ($days as $day => $count)
                            @php $text = Display::date(CarbonImmutable::parse($day)).': '.Display::number($count); @endphp
                            <li class="min-w-0 flex-1 rounded-t bg-emerald-500" title="{{ $text }}" style="height: {{ $count === 0 ? 1 : max(4, (int) round($count / $most * 100)) }}%"><span class="sr-only">{{ $text }}</span></li>
                        @endforeach
                    </ol>
                @endif
                <p class="help">{{ __('qr_codes.figures.help') }}</p>
            </section>
            <p class="text-xs text-gray-500">{{ __('qr_codes.made_on', ['date' => Display::date($code->created_at?->copy()->timezone('Asia/Dhaka'))]) }}@if ($code->creator) · {{ $code->creator->name }}@endif</p>
        </div>
    </div>
    @include('qr_codes::public._style')
    <script>
        document.querySelectorAll('[data-qr-switch]').forEach(function (box) {
            box.addEventListener('change', function () {
                document.querySelectorAll('#qr_live [data-field="' + box.dataset.qrSwitch + '"]').forEach(function (row) { row.hidden = ! box.checked; });
            });
        });
    </script>
</x-layouts.panel>
