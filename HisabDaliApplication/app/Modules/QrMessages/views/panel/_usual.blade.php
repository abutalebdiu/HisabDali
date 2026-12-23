{{-- M35.04 On /panel/qr_codes/usual: messages from every code of a kind. Needs $kinds (what this person sees), $may. Added by hand (batch 23). --}}
@php
    use App\Modules\QrMessages\Support\QrMessageSettings; use App\Modules\QrMessages\Support\QrMessageSwitch; use App\Support\Access\CurrentBusiness;
    $takes = QrMessageSettings::get('enabled') ? array_values(array_intersect(QrMessageSwitch::KINDS, array_keys($kinds))) : [];
@endphp
@if ($takes !== [])
    <section id="messages" class="mt-6 scroll-mt-24">
        <h2 class="font-semibold">{{ __('qr_messages.switch.usual_title') }}</h2>
        <p class="mt-1 mb-3 max-w-3xl text-sm text-gray-600">{{ __('qr_messages.switch.help') }}</p>
        <div class="grid gap-4 lg:grid-cols-3">
            @foreach ($takes as $k)
                <form method="POST" action="{{ route('panel.qr_messages.usual', $k) }}" class="card space-y-3 text-sm">
                    @csrf
                    @method('PUT')
                    <h3 class="font-semibold">{{ __('qr_codes.kinds.'.$k) }}</h3>
                    <label class="flex items-start gap-3"><input type="checkbox" name="messages" value="1" class="mt-0.5 h-4 w-4 accent-emerald-600" @checked(QrMessageSwitch::usual((string) CurrentBusiness::id(), $k)) @disabled(! $may)> <span class="font-medium">{{ __('qr_messages.switch.take') }}</span></label>
                    @if ($may)
                        <label class="flex items-start gap-3"><input type="checkbox" name="all" value="1" class="mt-0.5 h-4 w-4 accent-emerald-600"> <span>{{ __('qr_messages.switch.all') }}</span></label>
                        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                    @endif
                </form>
            @endforeach
        </div>
        <p class="help mt-3 max-w-3xl">{{ __('qr_messages.switch.usual_help') }} {{ __('qr_messages.switch.going_on') }}</p>
    </section>
@endif
