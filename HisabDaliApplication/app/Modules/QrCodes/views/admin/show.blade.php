{{-- M35.02 One QR code at HisabDali: what its page shows, and stopping it. Needs $code, $why, $page, $sum. Added by hand (batch 18). --}}
@php use App\Modules\QrCodes\Support\QrSettings; use App\Support\Access\Access; use App\Support\Display; [$least, $most] = (array) QrSettings::get('reason'); $at = fn ($t) => Display::date($t?->copy()->timezone('Asia/Dhaka')); @endphp
<x-layouts.admin :title="__('qr_codes.singular').' '.$code->number">
    <a href="{{ route('admin.qr_codes.index') }}" class="btn-link !px-0 !text-indigo-700">← {{ __('qr_codes.title') }}</a>
    <h1 class="mt-2 mb-4 font-mono text-xl font-semibold">{{ $code->numberText() }}</h1>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card text-sm">
            <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-[10rem_1fr]">
                <dt class="text-gray-500">{{ __('qr_codes.fields.kind') }}</dt><dd>{{ __('qr_codes.kinds.'.$code->kind) }}</dd>
                <dt class="text-gray-500">{{ __('qr_codes.fields.business') }}</dt><dd>@if (Access::allows('admin.business.view'))<a href="{{ route('admin.businesses.show', $code->business) }}" class="text-indigo-700 hover:underline">{{ $code->business?->name }}</a>@else{{ $code->business?->name }}@endif</dd>
                <dt class="text-gray-500">{{ __('qr_codes.fields.state') }}</dt><dd>{{ $code->stateLabel() }}</dd>
                <dt class="text-gray-500">{{ __('qr_codes.fields.made') }}</dt><dd>{{ $at($code->created_at) }}</dd>
                <dt class="text-gray-500">{{ __('qr_codes.figures.all') }}</dt><dd>{{ Display::number($sum['all']) }}</dd>
            </dl>
            @if ($code->isStopped())
                <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-rose-900">{{ __('qr_codes.admin.stopped', ['date' => $at($code->stopped_at), 'name' => $code->stopper?->name ?? '—', 'reason' => $code->stopped_reason]) }}</p>
            @endif
            @if (Access::allows('admin.qr.stop'))
                @if ($code->isStopped())
                    <form method="POST" action="{{ route('admin.qr_codes.resume', $code->id) }}" class="mt-3">@csrf<button class="btn-secondary">{{ __('qr_codes.admin.resume') }}</button></form>
                @else
                    <form method="POST" action="{{ route('admin.qr_codes.stop', $code->id) }}" class="mt-3 space-y-3">
                        @csrf
                        <x-form.textarea name="reason" :label="__('qr_codes.fields.reason')" minlength="{{ $least }}" maxlength="{{ $most }}" rows="2" :help="__('qr_codes.admin.reason_help')" required />
                        <button class="btn-danger">{{ __('qr_codes.admin.stop') }}</button>
                    </form>
                @endif
            @endif
        </section>
        <section>
            <h2 class="mb-2 font-semibold">{{ __('qr_codes.admin.page') }}</h2>
            @if ($why !== null)
                <p class="card text-sm text-gray-600">{{ __('qr_codes.public.plain.'.$why.'.title') }}</p>
            @endif
            <div @class(['qrp mt-2 max-w-md', 'opacity-60' => $why !== null])><div class="box">@include('qr_codes::public._facts')</div></div>
        </section>
    </div>
    @include('qr_codes::public._style')
</x-layouts.admin>
