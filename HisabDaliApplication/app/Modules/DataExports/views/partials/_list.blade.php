{{--
    M26.07 The last few exports of one person, on the website (personal) and on the panel
    (business). Added by hand. $exports, $linkRoute, $cancelRoute.
    Each ready part has its own download button (counted per part, FR-M26.07-11) behind the
    warning MSG-M26.07-06; a queued export can be cancelled and a ready file removed.
--}}
@php
    use App\Modules\DataExports\Support\DataExports;
    use App\Support\Display;
    $at = fn ($t) => $t ? Display::date($t->copy()->timezone('Asia/Dhaka')).' '.Display::digits($t->copy()->timezone('Asia/Dhaka')->format('H:i')) : '—';
@endphp
@if ($exports->isEmpty())
    <p class="mt-3 text-sm text-gray-500">{{ __('data_exports.my.none_yet') }}</p>
@else
    <ul class="mt-3 divide-y divide-gray-100">
        @foreach ($exports as $export)
            <li class="py-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-900">{{ $at($export->requested_at) }} · {{ __('data_exports.options.format.'.$export->format) }}</p>
                        <p class="text-xs text-gray-500">
                            @if ($export->status === 'ready')
                                {{ DataExports::size($export->file_size_bytes) }} · {{ __('data_exports.list.expires', ['date' => $at($export->expires_at)]) }}
                            @elseif ($export->status === 'expired' && $export->expired_reason)
                                {{ __('data_exports.options.expired_reason.'.$export->expired_reason) }}
                            @elseif ($export->status === 'failed' && $export->error_code)
                                {{ __('data_exports.list.error_code', ['code' => $export->error_code]) }}
                            @endif
                        </p>
                    </div>
                    @include('data_exports::partials._status', ['export' => $export])
                </div>
                @if ($export->isReady())
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($export->partList() as $part)
                            <form method="POST" action="{{ route($linkRoute, $export) }}" onsubmit="return confirm(@js(__('data_exports.msg.download_warning')))">
                                @csrf
                                <input type="hidden" name="part" value="{{ $part['n'] }}">
                                <button type="submit" class="btn-primary h-10 justify-center" @disabled($export->downloadsLeft((int) $part['n']) < 1)>
                                    {{ __('data_exports.list.download') }}@if (count($export->partList()) > 1) · {{ __('data_exports.list.part', ['n' => Display::number($part['n'])]) }}@endif
                                    <span class="ml-1 text-xs opacity-80">({{ __('data_exports.list.downloads_left', ['n' => Display::number($export->downloadsLeft((int) $part['n']))]) }})</span>
                                </button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @if (in_array($export->status, ['queued', 'ready'], true))
                    <form method="POST" action="{{ route($cancelRoute, $export) }}" class="mt-2" onsubmit="return confirm(@js(__('data_exports.list.cancel_confirm')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-link text-sm text-red-700">{{ $export->status === 'queued' ? __('data_exports.list.cancel') : __('data_exports.list.remove') }}</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
@endif
