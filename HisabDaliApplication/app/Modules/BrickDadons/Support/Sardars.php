<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Business;
use App\Modules\BrickDadons\Models\BrickDadon;
use App\Modules\BrickDadons\Models\BrickSardar;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M72.03 Sardars: the only writer of brick_sardars. A sardar is a contractor
 * with his own team: a supplier (2010), never one of the staff, so he is
 * there without HR too. Seasons and wages ask here who they are:
 *
 *     Sardars::options($business)        party id => name, those who still work here
 *     Sardars::is($business, $partyId)   is he one, working here or not?
 *
 * Added by hand (batch 42).
 */
final class Sardars
{
    public static function query(Business|string $business): Builder
    {
        return BrickSardar::query()->withoutGlobalScope('business')->where('brick_sardars.business_id', $business instanceof Business ? $business->getKey() : $business);
    }

    /** @return array<string, string> party id => name */
    public static function options(Business $business): array
    {
        return self::query($business)->where('is_active', true)->with('party')->get()->sortBy(fn (BrickSardar $s) => $s->party?->name)->mapWithKeys(fn (BrickSardar $s) => [(string) $s->party_id => (string) $s->party?->name])->all();
    }

    public static function find(Business $business, string $partyId): ?BrickSardar
    {
        return Str::isUuid($partyId) ? self::query($business)->where('party_id', $partyId)->with('party')->first() : null;
    }

    public static function is(Business $business, string $partyId): bool
    {
        return Str::isUuid($partyId) && self::query($business)->where('party_id', $partyId)->exists();
    }

    /**
     * @param  array{party_id?: ?string, who?: ?string, who_mobile?: ?string, works: list<string>, people?: ?int, from_where?: ?string, note?: ?string, is_active: bool}  $data
     *
     * @throws DadonException sardar_name, supplier, mobile_other, sardar_there
     */
    public static function save(Business $business, ?BrickSardar $sardar, array $data): BrickSardar
    {
        return DB::transaction(function () use ($business, $sardar, $data) {
            self::lock($business);
            $row = $sardar === null ? new BrickSardar : self::query($business)->lockForUpdate()->findOrFail($sardar->getKey());
            $new = ! $row->exists;

            if ($new) {
                $party = self::party($business, $data);
                self::is($business, (string) $party->getKey()) && throw new DadonException('sardar_there', ['name' => $party->name], filled($data['party_id'] ?? null) ? 'party_id' : 'who');
                $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey()]);
            }

            $row->forceFill(['works' => array_values(array_intersect(BrickSardar::WORKS, $data['works'])), 'people' => $data['people'] ?? null, 'from_where' => $data['from_where'] ?? null, 'note' => $data['note'] ?? null, 'is_active' => $data['is_active']])->save();
            Audit::record('commerce.brick.sardar.'.($new ? 'created' : 'updated'), $row->load('party'), summary: __('brick_sardars.audit.'.($new ? 'created' : 'updated'), ['name' => $row->party?->name], 'bn'), business: $business);

            return $row;
        });
    }

    /** Only one nothing was agreed with and who got nothing ahead; the supplier stays. @throws DadonException sardar_used */
    public static function delete(BrickSardar $sardar): void
    {
        DB::transaction(function () use ($sardar) {
            self::lock((string) $sardar->business_id);
            self::used($sardar) && throw new DadonException('sardar_used');
            Audit::record('commerce.brick.sardar.deleted', $sardar->load('party'), summary: __('brick_sardars.audit.deleted', ['name' => $sardar->party?->name], 'bn'), business: (string) $sardar->business_id);
            $sardar->delete();
        });
    }

    public static function used(BrickSardar $sardar): bool
    {
        return $sardar->deals()->exists() || BrickDadon::query()->withoutGlobalScope('business')->where('business_id', $sardar->business_id)->where('party_id', $sardar->party_id)->exists()
            || DB::table('work_entries')->where('business_id', $sardar->business_id)->where('party_id', $sardar->party_id)->exists();
    }

    /** The owner deletes the account: words about people of the closed kilns go, the figures stay in the books. */
    public static function forget(string $userId): void
    {
        $mine = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('brick_sardars')->whereIn('business_id', $mine())->update(['from_where' => null, 'note' => null, 'people' => null, 'updated_at' => now()]);
        DB::table('brick_deals')->whereIn('business_id', $mine())->update(['words' => null, 'updated_at' => now()]);
        DB::table('brick_settlings')->whereIn('business_id', $mine())->update(['words' => null, 'updated_at' => now()]);
    }

    /** One at a time for sardars, agreements and money ahead of a business; the business row before everything else, as every voucher does. */
    public static function lock(Business|string $business): void
    {
        $id = $business instanceof Business ? $business->getKey() : $business;
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['brick.dadons:'.$id]);
        Business::query()->whereKey($id)->lockForUpdate()->first();
    }

    /** Suppliers who may be picked for a new sardar. @return array<string, string> party id => name */
    public static function suppliers(Business $business): array
    {
        return self::parties($business)->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->whereNotIn('id', self::query($business)->select('party_id'))->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all();
    }

    /** One picked, one with the same mobile or the same name, or a new one; the mobile stays with the party. @param array<string, mixed> $data @throws DadonException */
    private static function party(Business $business, array $data): Party
    {
        if (filled($data['party_id'] ?? null)) {
            return (Str::isUuid($data['party_id']) ? self::parties($business)->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->find($data['party_id']) : null) ?? throw new DadonException('supplier', [], 'party_id');
        }

        $name = Str::squish((string) ($data['who'] ?? ''));
        $name === '' && throw new DadonException('sardar_name', [], 'who');
        $mobile = ($data['who_mobile'] ?? null) ?: null;
        $party = $mobile === null ? null : self::parties($business)->where('mobile', $mobile)->first();

        if ($party !== null && mb_strtolower((string) $party->name) !== mb_strtolower($name)) {
            throw new DadonException('mobile_other', ['name' => $party->name], 'who_mobile');
        }

        $party ??= self::parties($business)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($mobile !== null, fn ($q) => $q->whereNull('mobile'))->whereHas('roles', fn ($q) => $q->where('role_key', Suppliers::ROLE))->orderBy('created_at')->first();

        if ($party === null) {
            return Suppliers::quickAdd($business, mb_substr($name, 0, 100), $mobile);
        }

        Suppliers::ensureRole($party);

        return $party;
    }

    private static function parties(Business $business): Builder
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE);
    }
}
