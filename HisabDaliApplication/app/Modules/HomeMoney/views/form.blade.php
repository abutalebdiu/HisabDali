{{--
    M52.01 Write an expense or income of a home, or put one right. Sum first, then the heading, from where, which day; everything else can stay
    empty. Works without a script. Needs $kind, $was, $voucher (null = new), $accounts, $tiles, $maxMore, $near. Added by hand (batch 32).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('home_money.'.$k, $v);
    $title = $voucher ? $w('form.edit.'.$kind) : $w('write.'.$kind);
    $written = session('home_written');
    $more = (array) old('more', $was['more'] ?? []);
    $day = old('day', $was['day']);
    $account = old('account_id', $was['account_id']);
    $all = [...$tiles['first'], ...$tiles['more']];
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ $voucher ? route('panel.home_money.show', $voucher) : route('panel.home_money.index') }}" class="btn-link !px-0 text-sm">← {{ $w($voucher ? 'back' : 'title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>

    @if (is_array($written))
        <div class="mb-4 space-y-2 text-sm">
            @foreach ($written['budget'] as $line)<p @class(['rounded-lg border px-3 py-2', 'border-amber-300 bg-amber-50 text-amber-900 font-medium' => $line['bad'], 'border-gray-200 bg-white' => ! $line['bad']]) @if ($line['bad']) role="alert" @endif>{{ $line['text'] }}</p>@endforeach
            @if ($written['below'])<p class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-amber-900">{{ $written['below'] }} <a href="{{ route('panel.home_accounts.index') }}" class="btn-link">{{ $w('where') }}</a></p>@endif
            <p><a href="{{ route('panel.home_money.show', $written['id']) }}" class="btn-link !px-0">{{ $w('form.look') }}</a> {{ $w('form.next') }}</p>
        </div>
    @endif

    @if (! $voucher)
        <div class="mb-3 flex gap-2" role="group">
            @foreach (['expense', 'income'] as $k)<a href="{{ route('panel.home_money.create', ['kind' => $k]) }}" @if ($k === $kind) aria-current="page" @endif @class(['rounded-full border px-4 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $kind, 'border-gray-200 text-gray-700' => $k !== $kind])>{{ $w('kinds.'.$k) }}</a>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ $voucher ? route('panel.home_money.update', $voucher) : route('panel.home_money.store') }}" enctype="multipart/form-data" class="space-y-4" novalidate>
        @csrf @if ($voucher) @method('PUT') @endif
        <input type="hidden" name="kind" value="{{ $kind }}">
        <input type="hidden" name="form_key" value="{{ old('form_key', (string) \Illuminate\Support\Str::uuid()) }}">

        <section class="card space-y-4">
            <div>
                <label for="amount" class="label">{{ $w('fields.amount') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                <input type="text" inputmode="decimal" autocomplete="off" id="amount" name="amount" value="{{ old('amount', Display::number($was['amount'] ?? '')) }}" placeholder="{{ Display::number('0') }}" @if (! $voucher) autofocus @endif @class(['input !py-3 !text-2xl font-semibold', 'input-error' => $errors->has('amount')])>
                @error('amount')<p class="error">{{ $message }}</p>@enderror
            </div>
            @include('home_money::partials.tiles', ['tiles' => $tiles, 'picked' => old('heading', $was['heading'] ?? null)])
        </section>

        <section class="card space-y-4">
            <fieldset>
                <legend class="label">{{ $w('fields.account.'.$kind) }}</legend>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach ($accounts as $a)
                        <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="account_id" value="{{ $a['account']->getKey() }}" @checked($account === (string) $a['account']->getKey()) class="mt-0.5 accent-emerald-600">
                            <span class="min-w-0 break-words">{{ $a['account']->label() }}<span class="block text-xs text-gray-500">{{ Money::signed($a['balance']) }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('account_id')<p class="error">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset>
                <legend class="label">{{ $w('fields.day') }}</legend>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    @foreach (['today' => $w('today'), 'yesterday' => $w('yesterday'), 'other' => $w('form.other_day')] as $k => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-full border border-gray-300 bg-white px-3 py-1.5 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="day" value="{{ $k }}" @checked($day === $k) class="accent-emerald-600"> {{ $label }}</label>
                    @endforeach
                    <input type="date" name="other_day" value="{{ old('other_day', $was['other_day'] ?? '') }}" max="{{ now('Asia/Dhaka')->toDateString() }}" aria-label="{{ $w('form.other_day') }}" class="input !w-auto">
                </div>
                @error('day')<p class="error">{{ $message }}</p>@enderror
                @error('other_day')<p class="error">{{ $message }}</p>@enderror
            </fieldset>

            @if ($kind === 'expense')@includeIf('family::partials.whose', ['forId' => $was['member'] ?? null]) @includeIf('family_remits::partials.tick', ['tickVoucher' => $voucher])@endif

            <x-form.text name="words" :label="$w('fields.words')" :value="$was['words'] ?? null" :help="$w('form.words_help')" maxlength="300" />
        </section>

        <details class="card" @if ($more !== []) open @endif>
            <summary class="cursor-pointer font-medium">{{ $w('form.list') }}</summary>
            <p class="help">{{ $w('form.list_help') }}</p>
            <ol class="mt-3 space-y-3">
                @for ($i = 0; $i < min($maxMore, max(5, count($more) + 1)); $i++)
                    <li class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <input type="text" inputmode="decimal" autocomplete="off" name="more[{{ $i }}][amount]" value="{{ Display::number($more[$i]['amount'] ?? '') }}" placeholder="{{ $w('fields.amount') }}" aria-label="{{ $w('fields.amount') }} {{ Display::number($i + 2) }}" @class(['input', 'input-error' => $errors->has('more.'.$i.'.amount')])>
                        <select name="more[{{ $i }}][heading]" class="input" aria-label="{{ $w('fields.heading') }} {{ Display::number($i + 2) }}">
                            <option value="">{{ $w('form.same_heading') }}</option>
                            @foreach ($all as $t)<option value="{{ $t['id'] }}" @selected(($more[$i]['heading'] ?? null) === $t['id'])>{{ $t['label'] }}</option>@endforeach
                        </select>
                        <input type="text" name="more[{{ $i }}][words]" value="{{ $more[$i]['words'] ?? '' }}" maxlength="200" placeholder="{{ $w('form.what') }}" aria-label="{{ $w('form.what') }} {{ Display::number($i + 2) }}" class="input col-span-2">
                        @foreach (['amount', 'heading', 'words'] as $f)@error('more.'.$i.'.'.$f)<p class="error col-span-2 sm:col-span-4">{{ $message }}</p>@enderror @endforeach
                    </li>
                @endfor
            </ol>
        </details>

        <details class="card" @if ($errors->has('photo')) open @endif>
            <summary class="cursor-pointer font-medium">{{ $w('form.photo') }}</summary>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="input mt-3" aria-label="{{ $w('form.photo') }}">
            <p class="help">{{ $w('form.photo_help') }}</p>
            @error('photo')<p class="error">{{ $message }}</p>@enderror
        </details>

        <button type="submit" class="btn-primary w-full justify-center !py-3 !text-base sm:w-auto">{{ $w($voucher ? 'form.save_change' : 'form.save') }}</button>
    </form>

    @if ($near !== [])
        <section class="card mt-4 !border-amber-200 bg-amber-50 text-sm text-amber-900" aria-labelledby="budget-near">
            <h2 id="budget-near" class="font-semibold">{{ __('budgets.near_title') }}</h2>
            <ul class="mt-1 space-y-0.5">@foreach ($near as $text)<li>{{ $text }}</li>@endforeach</ul>
        </section>
    @endif
</x-layouts.panel>
