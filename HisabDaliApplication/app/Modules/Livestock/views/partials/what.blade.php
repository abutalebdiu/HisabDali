{{-- M30.02 What one record says, in one line. Needs $r (record). Added by hand (batch 25). --}}
@php
    use App\Modules\Livestock\Support\StockPick; use App\Support\Display;
    $bits = match ($r->kind) {
        'milk' => [__('livestock.line.milk', ['qty' => Display::quantity($r->qty), 'morning' => Display::quantity($r->detail('morning', 0)), 'evening' => Display::quantity($r->detail('evening', 0))])],
        'eggs' => [__('livestock.line.eggs', ['qty' => Display::number((int) $r->qty)]), $r->detail('broken') ? __('livestock.now.broken', ['n' => Display::number($r->detail('broken'))]) : null],
        'weight' => [__('livestock.line.weight', ['qty' => Display::quantity($r->qty)]), $r->detail('sample') ? __('livestock.line.sample', ['n' => Display::number($r->detail('sample'))]) : null],
        'birth' => [__('livestock.line.born', ['n' => Display::number((int) ($r->qty ?? $r->heads))]), $r->detail('dead_born') ? __('livestock.line.dead_born', ['n' => Display::number($r->detail('dead_born'))]) : null],
        'in', 'out', 'death' => [__('livestock.whys.'.$r->why).' '.__('livestock.line.heads', ['n' => Display::number(abs($r->heads))]), $r->qty ? __('livestock.now.kg', ['n' => Display::quantity($r->qty)]) : null, $r->detail('cause')],
        'count' => [__('livestock.line.found', ['n' => Display::number((int) $r->detail('found', 0))])],
        'water' => [__('livestock.works.'.$r->detail('work', 'other')), $r->detail('name'), $r->qty ? StockPick::amount($r->qty, $r->unit) : null],
        default => [$r->detail('name'), $r->qty ? StockPick::amount($r->qty, $r->unit) : null, $r->detail('dose')],
    };
    $bits[] = $r->batchKind?->name;
    $bits[] = $r->kind === 'note' ? $r->detail('note') : null;
@endphp
{{ implode(' · ', array_filter($bits, fn ($b) => $b !== null && $b !== '')) }}
