<?php

namespace App\Modules\Tenants\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Models\TenantPaper;
use App\Support\Audit\Audit;
use App\Support\Security\SensitiveData;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.01 The only writer of rent_tenant_papers: NID number, pictures, and
 * who to call. All of it is optional. A picture is drawn again as a smaller
 * JPEG (where it was taken is gone) and encrypted before it touches the
 * private disk; it has no public address, and every look is written down.
 *
 * due() lists who left longer ago than the setting says and whose papers are
 * still here; nothing goes by itself, clear() does it on a press and for
 * good. The change log never holds a number, a mobile or a name. Added by
 * hand (batch 33).
 */
final class TenantPapers
{
    public static function of(Party $party): ?TenantPaper
    {
        return TenantPaper::query()->withoutGlobalScope('business')->where('business_id', $party->business_id)->where('party_id', $party->getKey())->first();
    }

    /**
     * @param  array<string, mixed>  $data  nid and emergency_mobile (empty = as they are), remove_nid, remove_emergency_mobile, emergency_name, emergency_relation
     * @param  array<string, UploadedFile>  $pictures  by kind
     * @param  list<string>  $drop  pictures to take away
     *
     * @throws RentException photo
     */
    public static function save(Business $business, Party $party, array $data, array $pictures, array $drop, string $userId): void
    {
        $paths = [];

        try {
            foreach (array_intersect_key($pictures, TenantPaper::PICTURES) as $kind => $file) {
                $paths[$kind] = self::store($file, (string) $business->getKey(), $kind);
            }

            DB::transaction(function () use ($business, $party, $data, $paths, $drop, $userId) {
                RentSettings::lock($business);
                $row = TenantPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->lockForUpdate()->first()
                    ?? (new TenantPaper)->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId]);
                $fields = [];

                foreach (['nid', 'emergency_mobile'] as $field) {
                    if (filled($data[$field] ?? null) || ($data['remove_'.$field] ?? false)) {
                        $row->{$field} = filled($data[$field] ?? null) ? (string) $data[$field] : null;
                        $fields[] = $field;
                    }
                }

                $contact = Houses::pack(Houses::clean(['name' => $data['emergency_name'] ?? null, 'relation' => $data['emergency_relation'] ?? null]));

                if ($contact !== $row->data) {
                    $row->data = $contact;
                    $fields[] = 'emergency_name';
                }

                $gone = [];

                foreach (TenantPaper::PICTURES as $kind => $column) {
                    if (isset($paths[$kind]) || (in_array($kind, $drop, true) && $row->has($kind))) {
                        $gone[] = $row->getAttribute($column);
                        $row->forceFill([$column => $paths[$kind] ?? null]);
                        $fields[] = $kind;
                    }
                }

                if ($fields === []) {
                    return;
                }

                $row->isEmpty() ? $row->delete() : $row->save();
                self::later($gone);
                Audit::record('home.rent.tenant.papers_saved', $row, summary: __('rent_papers.audit.saved', [], 'bn'), meta: ['fields' => $fields], business: $business);
            });
        } catch (\Throwable $e) {
            array_map(self::drop(...), $paths);

            throw $e;
        }
    }

    /** A look at the whole number. */
    public static function seen(TenantPaper $paper, string $what): void
    {
        Audit::record('home.rent.tenant.papers_seen', $paper, summary: __('rent_papers.audit.seen', [], 'bn'), meta: ['fields' => [$what]], business: (string) $paper->business_id);
    }

    /** The caller has checked who asks. */
    public static function show(TenantPaper $paper, string $kind): Response
    {
        $path = $paper->getAttribute(TenantPaper::PICTURES[$kind] ?? '-');
        abort_unless(filled($path) && self::disk()->exists($path), 404);
        self::seen($paper, $kind);

        return response(SensitiveData::decrypt((string) self::disk()->get($path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** People who live nowhere here any more since more than the days of the setting, and whose papers are still kept; the oldest first. @return Collection<int, object{party: Party, paper: TenantPaper, last: RentTenancy}> */
    public static function due(Business $business): Collection
    {
        $before = CarbonImmutable::parse(RentSettings::today())->subDays((int) RentSettings::of($business)['papers_days'])->toDateString();
        $papers = TenantPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('party')->get()->keyBy(fn (TenantPaper $p) => (string) $p->party_id);
        $stays = $papers->isEmpty() ? collect() : Tenancies::query($business)->whereIn('party_id', $papers->keys()->all())->with('unit.house')->get()->groupBy(fn (RentTenancy $t) => (string) $t->party_id);

        return $stays->filter(fn (Collection $all) => $all->every(fn (RentTenancy $t) => $t->until_on !== null) && $all->max(fn (RentTenancy $t) => $t->until_on->toDateString()) < $before)
            ->map(fn (Collection $all, string $id) => (object) ['party' => $papers[$id]->party, 'paper' => $papers[$id], 'last' => $all->sortByDesc(fn (RentTenancy $t) => $t->until_on->toDateString())->first()])
            ->sortBy(fn (object $r) => $r->last->until_on->toDateString())->values();
    }

    /** NID, who to call and pictures of a person go for good. @param string $why old, asked or mistake @return bool there was something */
    public static function clear(Business $business, Party $party, string $why): bool
    {
        return DB::transaction(function () use ($business, $party, $why) {
            RentSettings::lock($business);
            $row = TenantPaper::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->lockForUpdate()->first();

            if ($row === null) {
                return false;
            }

            Audit::record('home.rent.tenant.papers_removed', $row, summary: __('rent_papers.audit.removed', [], 'bn'), meta: ['why' => $why], business: $business);
            self::later(array_map(fn (string $c) => $row->getAttribute($c), array_values(TenantPaper::PICTURES)));
            $row->delete();

            return true;
        });
    }

    /** Papers of closed businesses, files too. @param list<string> $businessIds */
    public static function forget(array $businessIds): void
    {
        $rows = TenantPaper::query()->withoutGlobalScope('business')->whereIn('business_id', $businessIds);
        self::later($rows->get()->flatMap(fn (TenantPaper $p) => array_map(fn (string $c) => $p->getAttribute($c), array_values(TenantPaper::PICTURES)))->all());
        $rows->delete();
    }

    public static function disk(): Filesystem
    {
        return SellerStores::disk();
    }

    /** @throws RentException photo */
    private static function store(UploadedFile $file, string $businessId, string $field): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) RentSettings::get('photo_side'));
        $path = 'businesses/'.$businessId.'/rent_tenants/'.Str::uuid7().'.enc';

        if ($small === null || ! self::disk()->put($path, SensitiveData::encrypt($small))) {
            throw new RentException('photo', [], $field, 'rent_papers');
        }

        return $path;
    }

    /** The files go when the step stands. @param list<?string> $paths */
    private static function later(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        $paths === [] || DB::afterCommit(fn () => array_map(self::drop(...), $paths));
    }

    private static function drop(string $path): void
    {
        self::disk()->delete($path);
    }
}
