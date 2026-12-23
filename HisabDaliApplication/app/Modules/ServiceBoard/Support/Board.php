<?php

namespace App\Modules\ServiceBoard\Support;

use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceProviders\Models\Provider;
use App\Support\BanglaInput;
use App\Support\Site\Locations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * M81.15 The board of all bookings of services: first what needs a hand,
 * tab by tab with the latest first, then everything. It only reads. Added by
 * hand (batch 23).
 */
final class Board
{
    /**
     * waiting: asked, no answer yet. pick: the buyer has to choose again. idle: its time came and nobody went, or somebody set off and never
     * began. running: begun, and the slot is long over. quotes, moves, bills: they wait for somebody.
     */
    public const TABS = ['waiting', 'pick', 'idle', 'running', 'quotes', 'moves', 'bills', 'all'];

    private function __construct(
        public readonly string $tab,
        public readonly string $search,
        public readonly ?string $state,
        public readonly ?string $kind,
        public readonly ?string $district,
        public readonly ?string $day,
        public readonly ?Provider $provider,
    ) {}

    public static function read(Request $request): self
    {
        $text = fn (string $key) => is_string($request->query($key)) ? trim((string) $request->query($key)) : '';
        $kind = $text('kind');
        $day = (string) BanglaInput::digits($text('day'));
        $provider = $text('provider');
        $given = in_array($text('status'), self::TABS, true) ? $text('status') : null;
        $search = mb_substr($text('q'), 0, 60);
        $state = in_array($text('state'), ServiceBooking::STATES, true) ? $text('state') : null;

        return new self(
            // Who looks for something, or for a state, means all of them.
            $given ?? ($search !== '' || $state !== null ? 'all' : self::first()),
            $search,
            $state,
            Str::isUuid($kind) && ServiceCategory::query()->whereKey($kind)->exists() ? $kind : null,
            Locations::district($text('district')) === null ? null : $text('district'),
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && Carbon::canBeCreatedFromFormat($day, 'Y-m-d') ? $day : null,
            $provider === '' ? null : Provider::query()->where('number', mb_substr($provider, 0, 20))->first(),
        );
    }

    /** The first tab with something in it. */
    private static function first(): string
    {
        foreach (self::TABS as $tab) {
            if ($tab === 'all' || self::only($tab, ServiceBooking::query())->exists()) {
                return $tab;
            }
        }

        return 'all';
    }

    /** @return array<string, string> what the links keep */
    public function keep(): array
    {
        return array_filter(['q' => $this->search, 'state' => $this->state, 'kind' => $this->kind, 'district' => $this->district, 'day' => $this->day, 'provider' => $this->provider?->number], filled(...));
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        return collect(self::TABS)->mapWithKeys(fn (string $t) => [$t => $this->query($t)->count()])->all();
    }

    public function query(?string $tab = null): Builder
    {
        $query = self::only($tab ?? $this->tab, ServiceBooking::query());

        return $this->find($query)
            ->when($this->state !== null, fn (Builder $q) => $q->where('service_bookings.state', $this->state))
            ->when($this->kind !== null, fn (Builder $q) => $q->whereHas('item', fn (Builder $i) => $i->where('service_category_id', $this->kind)))
            ->when($this->district !== null, fn (Builder $q) => $q->where('service_bookings.district', $this->district))
            ->when($this->day !== null, fn (Builder $q) => $q->where('service_bookings.day', $this->day))
            // Also one that was asked before and is out of it now.
            ->when($this->provider !== null, fn (Builder $q) => $q->whereHas('asks', fn (Builder $a) => $a->where('service_provider_id', $this->provider->getKey())));
    }

    /** The rows of a page: whoever waits longest comes first; all of them the newest first. */
    public function rows(): Builder
    {
        $query = $this->query()->with(['item.category']);

        match ($this->tab) {
            'waiting' => $query->orderBy('answer_by'),
            'pick' => $query->withMax('steps', 'created_at')->orderBy('steps_max_created_at'),
            'idle', 'running' => $query->orderBy($this->tab === 'idle' ? 'starts_at' : 'ends_at'),
            'quotes' => $query->withMin(['quotes' => fn ($q) => $q->where('state', ServiceQuote::SENT)], 'sent_at')->orderBy('quotes_min_sent_at'),
            'moves' => $query->addSelect(['move_until' => self::moves()->select('answer_by')->limit(1)])->orderBy('move_until'),
            'bills' => $query->withMin(['bills' => fn ($q) => $q->whereIn('state', ServiceBill::OPEN)], 'issued_at')->orderBy('bills_min_issued_at'),
            default => $query->orderByDesc('service_bookings.created_at')->orderByDesc('service_bookings.number'),
        };

        return $query->orderBy('service_bookings.id');
    }

    /** Since when, or until when, a row of this tab waits. */
    public function moment(ServiceBooking $row): ?Carbon
    {
        $at = match ($this->tab) {
            'waiting' => $row->answer_by,
            'pick' => $row->getAttribute('steps_max_created_at'),
            'idle' => $row->state === ServiceBooking::ON_THE_WAY ? $row->ends_at : $row->starts_at,
            'running' => $row->ends_at,
            'quotes' => $row->getAttribute('quotes_min_sent_at'),
            'moves' => $row->getAttribute('move_until'),
            'bills' => $row->getAttribute('bills_min_issued_at'),
            default => null,
        };

        return $at === null ? null : Carbon::parse($at);
    }

    private static function only(string $tab, Builder $query): Builder
    {
        $state = fn (string ...$s) => $query->whereIn('service_bookings.state', $s);

        return match ($tab) {
            'waiting' => $state(ServiceBooking::REQUESTED),
            'pick' => $state(ServiceBooking::PICK),
            'idle' => $query->where(fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->where('service_bookings.state', ServiceBooking::CONFIRMED)->where('service_bookings.starts_at', '<=', now()))
                ->orWhere(fn (Builder $w) => $w->where('service_bookings.state', ServiceBooking::ON_THE_WAY)->where('service_bookings.ends_at', '<=', now()))),
            'running' => $state(ServiceBooking::STARTED)->where('service_bookings.ends_at', '<=', now()),
            'quotes' => $state(ServiceBooking::STARTED)->whereHas('quotes', fn (Builder $q) => $q->where('state', ServiceQuote::SENT)->where('sent_at', '<=', now()->subHours((int) BoardRules::get('quote_hours')))),
            'moves' => $state(ServiceBooking::CONFIRMED)->whereExists(self::moves()->selectRaw('1')->toBase()),
            'bills' => $query->whereHas('bills', fn (Builder $q) => $q->whereIn('state', ServiceBill::OPEN)->where('issued_at', '<=', now()->subDays((int) BoardRules::get('bill_days')))),
            default => $query,
        };
    }

    /** Time changes that wait, tied to the booking of the outer query. */
    private static function moves(): Builder
    {
        return ServiceMove::query()->open()->whereColumn('service_moves.service_booking_id', 'service_bookings.id');
    }

    /** By number, the last digits of the buyer's mobile (four and more), or the provider's name. */
    private function find(Builder $query): Builder
    {
        if ($this->search === '') {
            return $query;
        }

        $term = (string) BanglaInput::digits($this->search);
        $like = fn (string $s) => '%'.addcslashes(mb_strtolower($s), '%_\\').'%';
        $digits = (string) preg_replace('/\D/', '', $term);
        $bare = preg_match('/^[\d\s+()-]+$/', $term) === 1;

        return $query->where(function (Builder $q) use ($like, $term, $digits, $bare) {
            $q->whereRaw('lower(service_bookings.number) like ?', [$like($term)])->orWhereRaw('lower(service_bookings.provider_name) like ?', [$like($this->search)]);

            if ($bare && strlen($digits) >= 4) {
                $q->orWhere('service_bookings.buyer_mobile', 'like', '%'.(strlen($digits) === 11 ? ltrim($digits, '0') : $digits));
            }
        });
    }
}
