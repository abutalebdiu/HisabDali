{{--
    M10.03 The linked person's read-only view of their account with one
    business (FR-M10.03-08). The business's "পাবো" reads "আপনার দেনা" and
    its "দেবো" reads "আপনার পাওনা" (BR-M10.03-02). No voucher notes.
    Written by hand (batch 8).
--}}
@php
    use App\Modules\Stock\Support\Num;
    use App\Support\Display;
    $net = $data['net'];
    $side = fn (int $n) => $n > 0 ? __('party_links.statement.you_owe') : ($n < 0 ? __('party_links.statement.you_get') : __('party_links.statement.settled'));
@endphp

<x-layouts.site :title="$data['business']->name">
    @include('site.partials.page-head', ['heading' => $data['business']->name, 'intro' => __('party_links.statement.intro'), 'parent' => [__('party_links.mine.title'), route('account.party_links.index')]])

    <section class="mx-auto max-w-4xl px-4 py-8 space-y-5">
        <div class="card">
            <p class="text-lg font-semibold">{{ $data['business']->name }} · {{ $side($net) }} {{ Display::money(Num::taka(abs($net))) }}</p>
            <form method="GET" action="{{ route('account.party_links.statement', $link->id) }}" class="mt-3 flex flex-wrap items-end gap-2">
                <label class="text-sm">{{ __('party_links.statement.from') }} <input type="date" name="from" value="{{ $data['from'] }}" class="input"></label>
                <label class="text-sm">{{ __('party_links.statement.to') }} <input type="date" name="to" value="{{ $data['to'] }}" class="input"></label>
                <button type="submit" class="btn-secondary">{{ __('party_links.statement.show') }}</button>
            </form>
        </div>

        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('party_links.statement.date') }}</th>
                        <th>{{ __('party_links.statement.paper') }}</th>
                        <th class="text-right">{{ __('party_links.statement.you_owe') }}</th>
                        <th class="text-right">{{ __('party_links.statement.you_get') }}</th>
                        <th class="text-right">{{ __('party_links.statement.balance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ Display::date(\Carbon\CarbonImmutable::parse($data['from'])) }}</td>
                        <td>{{ __('party_links.statement.opening') }}</td>
                        <td></td><td></td>
                        <td class="text-right">{{ $side($data['opening']) }} {{ Display::money(Num::taka(abs($data['opening']))) }}</td>
                    </tr>
                    @forelse ($data['rows'] as $row)
                        <tr>
                            <td>{{ Display::date(\Carbon\CarbonImmutable::parse($row['date'])) }}</td>
                            <td>{{ $row['number'] }}@if ($row['description'])<span class="block text-xs text-gray-600">{{ $row['description'] }}</span>@endif</td>
                            <td class="text-right">{{ $row['debit'] > 0 ? Display::money(Num::taka($row['debit'])) : '' }}</td>
                            <td class="text-right">{{ $row['credit'] > 0 ? Display::money(Num::taka($row['credit'])) : '' }}</td>
                            <td class="text-right">{{ $side($row['running']) }} {{ Display::money(Num::taka(abs($row['running']))) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-gray-600">{{ __('party_links.statement.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.site>
