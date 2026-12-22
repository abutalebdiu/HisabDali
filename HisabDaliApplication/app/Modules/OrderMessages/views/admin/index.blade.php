{{--
    M22.04 Order messages (platform admin): a switch for each event and way,
    the SMS limits, and the last SMS. Needs $settings, $month, $quiet, $last.
    Added by hand (batch 15).
--}}
@php
    use App\Modules\OrderMessages\Models\OrderSms; use App\Modules\OrderMessages\Support\OrderEvents; use App\Support\Display;
    $again = old('change_reason') !== null;
@endphp
<x-layouts.admin :title="__('order_messages.title')">
    <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">{{ __('order_messages.title') }}</h1>
    <p class="mt-2 mb-4 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('order_messages.intro') }}</p>

    <dl class="mb-4 grid gap-3 sm:grid-cols-2">
        @foreach ([OrderSms::PLATFORM, OrderSms::SELLER] as $payer)
            <div class="card"><dt class="text-sm text-gray-600">{{ __('order_messages.month') }} · {{ __('order_messages.month_'.$payer) }}</dt><dd class="mt-1 font-semibold">{{ __('order_messages.parts', ['count' => Display::number($month[$payer]['n']), 'parts' => Display::number($month[$payer]['segments'])]) }}</dd></div>
        @endforeach
    </dl>

    <form method="POST" action="{{ route('admin.order_messages.update') }}" class="space-y-6" novalidate>
        @csrf
        @method('PUT')
        @foreach ([OrderEvents::BUYER, OrderEvents::SELLER] as $side)
            @php $channels = $side === OrderEvents::BUYER ? ['app', 'push', 'sms'] : ['push']; @endphp
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('order_messages.sides.'.$side) }}</h2>
                <p class="help">{{ __('order_messages.side_help.'.$side) }}@if ($side === OrderEvents::BUYER) {{ __('order_messages.channel_help') }}@endif</p>
                <div class="mt-3 overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>{{ __('order_messages.event') }}</th>@foreach ($channels as $channel)<th class="text-center">{{ __('order_messages.channels.'.$channel) }}</th>@endforeach<th>{{ __('order_messages.words') }}</th></tr></thead>
                        <tbody>
                            @foreach (OrderEvents::of($side) as $event => $row)
                                <tr>
                                    <td class="min-w-48">{{ OrderEvents::label($side, $event) }}@if ($row['must'] ?? false)<span class="block text-xs text-gray-500">{{ __('order_messages.must') }}</span>@endif</td>
                                    @foreach ($channels as $channel)
                                        <td class="text-center">@isset($settings['switches'][$side][$event][$channel])<input type="checkbox" name="on[{{ $side }}][{{ $event }}][{{ $channel }}]" value="1" @checked($again ? old('on.'.$side.'.'.$event.'.'.$channel) : $settings['switches'][$side][$event][$channel]) class="h-4 w-4 rounded border-gray-300 text-indigo-600" aria-label="{{ OrderEvents::label($side, $event) }}: {{ __('order_messages.channels.'.$channel) }}">@else<span class="text-xs text-gray-500">{{ __('order_messages.always') }}</span>@endisset</td>
                                    @endforeach
                                    <td class="text-sm">
                                        @foreach ($row['keys'] as $key)
                                            <a href="{{ route('admin.order_messages.edit', [$side, $key]) }}" class="mr-3 inline-block text-indigo-700 hover:underline">{{ __('order_messages.notices.'.$side.'.'.$key) }}@if (isset($settings['texts'][$side.'.'.str_replace('.', '-', $key)])) <span class="text-xs text-gray-500">({{ __('order_messages.own_words') }})</span>@endif</a>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('order_messages.limits_title') }}</h2>
            <p class="help">{{ __('order_messages.night', $quiet) }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (['max_per_order', 'daily_max'] as $key)
                    <x-form.number :name="$key" :label="__('order_messages.fields.'.$key)" :value="$settings['limits'][$key]" :decimals="0" required :help="__('order_messages.help.'.$key)" />
                @endforeach
                <x-form.textarea name="change_reason" :label="__('order_messages.fields.change_reason')" :help="__('order_messages.help.change_reason')" maxlength="200" rows="2" required />
            </div>
        </section>

        @allowed('admin.order_message.update')
        <button type="submit" class="btn-primary h-11 px-6 !bg-indigo-600 hover:!bg-indigo-700">{{ __('order_messages.save') }}</button>
        @endallowed
    </form>

    <section class="mt-8">
        <h2 class="mb-2 font-semibold text-gray-900">{{ __('order_messages.last') }}</h2>
        @include('order_messages::partials.list', ['rows' => $last, 'admin' => true])
        <div class="mt-4">{{ $last->links() }}</div>
    </section>
</x-layouts.admin>
