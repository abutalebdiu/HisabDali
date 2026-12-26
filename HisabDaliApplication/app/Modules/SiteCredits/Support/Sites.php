<?php

namespace App\Modules\SiteCredits\Support;

use App\Models\Business;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Models\SiteSale;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M64.02 The only writer of customer_sites. The customer is a party, chosen or
 * new the common way; the place is kept encrypted and never told in the audit
 * log. A site with sales is closed, not deleted. Added by hand (batch 38).
 */
final class Sites
{
    /** @return Builder<CustomerSite> */
    public static function query(Business $b): Builder
    {
        return CustomerSite::query()->withoutGlobalScope('business')->where('business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): CustomerSite
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['party', 'receiver'])->find($id) ?? abort(404);
    }

    /** Locked, inside a transaction. @throws SiteException site */
    public static function lock(Business $b, ?string $id): CustomerSite
    {
        return (Str::isUuid($id) ? self::query($b)->lockForUpdate()->find($id) : null)?->load(['party', 'receiver']) ?? throw new SiteException('site', [], 'site_id');
    }

    /** Open sites for a form: id => "customer · site". @return Collection<int, CustomerSite> */
    public static function open(Business $b, ?string $partyId = null): Collection
    {
        return self::query($b)->where('state', CustomerSite::OPEN)->when($partyId, fn ($q) => $q->where('party_id', $partyId))->with('party')->get()->sortBy(fn (CustomerSite $s) => mb_strtolower($s->party?->name.' '.$s->name))->values();
    }

    /** @return array<string, string> */
    public static function options(Business $b, ?string $partyId = null): array
    {
        return self::open($b, $partyId)->mapWithKeys(fn (CustomerSite $s) => [(string) $s->getKey() => ($partyId ? '' : $s->party?->name.' · ').$s->name])->all();
    }

    /** $data: party_id or party_name and party_mobile, name, place, receiver_name, receiver_party_id, limit (taka), note. @param array<string, mixed> $data @throws SiteException party, name_taken, receiver */
    public static function add(Business $b, array $data, ?string $userId): CustomerSite
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::party($b, $data);
            self::free($b, $party, (string) $data['name'], null);
            $site = new CustomerSite;
            $site->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId] + self::words($b, $data))->save();
            $site->setRelation('party', $party);
            CategoryVouchers::giveRole((string) $party->getKey(), 'customer');
            Audit::record('commerce.hardware.site.created', $site, summary: (string) __('site_credits.audit.created', ['name' => $site->name], 'bn'), business: $b);

            return $site;
        });
    }

    /** @param array<string, mixed> $data @throws SiteException name_taken, receiver */
    public static function change(Business $b, CustomerSite $site, array $data): void
    {
        DB::transaction(function () use ($b, $site, $data) {
            $row = self::lock($b, (string) $site->getKey());
            $row->isOpen() && self::free($b, $row->party, (string) $data['name'], $row);
            $row->forceFill(self::words($b, $data));
            // The place is encrypted anew each time: it is changed only when its words are.
            $changed = array_values(array_filter(array_keys($row->getDirty()), fn (string $k) => $k !== 'place' || $row->place !== $site->place));
            $row->save();
            $changed === [] || Audit::record('commerce.hardware.site.updated', $row, summary: (string) __('site_credits.audit.updated', ['name' => $row->name], 'bn'), meta: ['fields' => $changed], business: $b);
        });
    }

    /** Closed; with something still owed only knowingly, with a word. @throws SiteException owes, closed */
    public static function close(Business $b, CustomerSite $site, ?string $word): void
    {
        DB::transaction(function () use ($b, $site, $word) {
            $row = self::lock($b, (string) $site->getKey());
            $row->isOpen() || throw new SiteException('closed', ['name' => $row->name]);
            $left = SiteBook::figures($b, collect([$row]))[(string) $row->getKey()]['left'];
            $left !== 0 && blank($word) && throw new SiteException('owes', ['sum' => Money::show(abs($left))], 'word');
            $row->forceFill(['state' => CustomerSite::CLOSED, 'closed_on' => self::today(), 'closed_word' => $word ?: null])->save();
            Audit::record('commerce.hardware.site.closed', $row, summary: (string) __('site_credits.audit.closed', ['name' => $row->name], 'bn'), meta: ['owed' => $left !== 0], business: $b);
        });
    }

    /** @throws SiteException name_taken */
    public static function reopen(Business $b, CustomerSite $site): void
    {
        DB::transaction(function () use ($b, $site) {
            $row = self::lock($b, (string) $site->getKey());
            self::free($b, $row->party, $row->name, $row);
            $row->forceFill(['state' => CustomerSite::OPEN, 'closed_on' => null, 'closed_word' => null])->save();
            Audit::record('commerce.hardware.site.opened', $row, summary: (string) __('site_credits.audit.opened', ['name' => $row->name], 'bn'), business: $b);
        });
    }

    /** Written by mistake: gone, but only while nothing was sold for it. @throws SiteException has_sales */
    public static function remove(Business $b, CustomerSite $site): void
    {
        DB::transaction(function () use ($b, $site) {
            $row = self::lock($b, (string) $site->getKey());
            SiteSale::query()->withoutGlobalScope('business')->where('customer_site_id', $row->getKey())->exists() && throw new SiteException('has_sales', ['name' => $row->name]);
            $row->delete();
            Audit::record('commerce.hardware.site.deleted', $row, summary: (string) __('site_credits.audit.deleted', ['name' => $row->name], 'bn'), business: $b);
        });
    }

    /** Names, places and words of the sites of businesses this owner had; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('customer_sites')->whereIn('business_id', $closed)->update(['name' => DB::raw("'-' || right(id::text, 12)"), 'place' => null, 'receiver_name' => null, 'receiver_party_id' => null, 'note' => null, 'closed_word' => null]);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @throws SiteException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine()->find($data['party_id']) ?? throw new SiteException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $mobile = ($data['party_mobile'] ?? null) ?: null;
        $name === '' && throw new SiteException('party', [], 'party_id');
        $same = $mobile !== null ? $mine()->where('mobile', $mobile)->first() : $mine()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($same !== null) {
            return $same;
        }

        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->forceFill(['business_id' => $b->getKey()])->save();
        Audit::record('core.party.party.created', $party, summary: (string) __('site_credits.audit.party', ['name' => $name], 'bn'), meta: ['source' => 'site_credits'], business: $b);

        return $party;
    }

    private static function free(Business $b, Party $party, string $name, ?CustomerSite $but): void
    {
        self::query($b)->where('party_id', $party->getKey())->where('state', CustomerSite::OPEN)->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->when($but, fn ($q) => $q->whereKeyNot($but->getKey()))->exists()
            && throw new SiteException('name_taken', ['name' => $name, 'party' => $party->name], 'name');
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws SiteException receiver */
    private static function words(Business $b, array $data): array
    {
        $receiver = null;

        if (filled($data['receiver_party_id'] ?? null)) {
            $receiver = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($data['receiver_party_id']) ?? throw new SiteException('receiver', [], 'receiver_party_id');
        }

        return ['name' => trim((string) $data['name']), 'place' => ($data['place'] ?? null) ?: null, 'receiver_party_id' => $receiver?->getKey(), 'receiver_name' => $receiver === null ? (($data['receiver_name'] ?? null) ?: null) : null,
            'limit_paisa' => filled($data['limit'] ?? null) ? Money::toPaisa((string) $data['limit']) : null, 'note' => ($data['note'] ?? null) ?: null];
    }
}
