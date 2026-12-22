{{--
    M35.01 The QR card on the page of a record, for any module's show page:

        @include('qr_codes::partials.button', ['record' => $asset])

    record: the open business, or an Asset or Lot of it. Shows nothing while
    module M35 is off, for a plot of land, or when the person may not see QR
    codes. Added by hand (batch 18).
--}}
@php
    use App\Modules\QrCodes\Support\QrCodes; use App\Modules\QrCodes\Support\QrMatrix; use App\Modules\QrCodes\Support\QrSubjects; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness;
    $qrKind = QrSubjects::kindOf($record);
    $qrShow = $qrKind !== null && Access::allows('core.qr.code.view') && QrCodes::moduleOn(CurrentBusiness::get());
    $qrCode = $qrShow ? QrCodes::current((string) CurrentBusiness::id(), $qrKind, (string) $record->getKey()) : null;
    $qrMake = $qrShow && $qrCode === null && QrSubjects::isOpen($record) && Access::allows('core.qr.code.create');
@endphp
@if ($qrCode !== null || $qrMake)
    <section class="card text-sm" aria-label="{{ __('qr_codes.singular') }}">
        <h2 class="font-semibold">{{ __('qr_codes.singular') }}</h2>
        @if ($qrCode !== null)
            <div class="mt-2 flex items-center gap-3">
                <a href="{{ route('panel.qr_codes.show', $qrCode) }}" @class(['block h-20 w-20 shrink-0', 'opacity-30' => ! $qrCode->isOn()])>{!! QrMatrix::svg($qrCode->url(), label: __('qr_codes.picture', ['number' => $qrCode->number])) !!}</a>
                <div>
                    <p class="font-mono">{{ $qrCode->numberText() }}</p>
                    <p class="text-gray-600">{{ $qrCode->stateLabel() }}</p>
                    <p class="mt-1 flex flex-wrap gap-x-3"><a href="{{ route('panel.qr_codes.show', $qrCode) }}" class="btn-link !px-0">{{ __('qr_codes.open') }}</a>
                        @if ($qrCode->isOn()) @allowed('core.qr.code.print')<a href="{{ route('panel.qr_codes.print', ['codes' => [$qrCode->id]]) }}" class="btn-link !px-0" target="_blank" rel="noopener">{{ __('qr_codes.print.button') }}</a>@endallowed @endif</p>
                </div>
            </div>
        @else
            <p class="mt-1 text-gray-600">{{ __('qr_codes.make_help.'.$qrKind) }}</p>
            <form method="POST" action="{{ route('panel.qr_codes.store') }}" class="mt-2">
                @csrf
                <input type="hidden" name="kind" value="{{ $qrKind }}"><input type="hidden" name="subjects[]" value="{{ $record->getKey() }}">
                <button type="submit" class="btn-secondary">{{ __('qr_codes.make') }}</button>
            </form>
        @endif
    </section>
@endif
