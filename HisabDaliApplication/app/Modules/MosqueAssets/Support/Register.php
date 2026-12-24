<?php

namespace App\Modules\MosqueAssets\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueAssets\Models\MosqueAsset;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M48.07 The only writer of mosque_assets. The asset itself is added,
 * changed and put away the way of M33 (AssetRegister), with its code and its
 * own change log. Of the row beside it only the names of the fields that
 * changed are written down, never a number of a deed, a name or a rent.
 * Added by hand (batch 30).
 */
final class Register
{
    /** Columns of the row for land and buildings, and for things. */
    public const PLACE = ['mouza', 'dag', 'khatian', 'deed_no', 'deed_on', 'waqf_no', 'mutawalli', 'used_for', 'used_by', 'rent_paisa', 'rent_per', 'rent_from', 'rent_words', 'dispute'];

    public const THING = ['pieces', 'kept_at', 'condition', 'looked_on'];

    /**
     * Adds an asset with its row, or changes both.
     *
     * @param  array<string, mixed>  $core  name, address, notes, area_value, area_unit, purchase_date, purchase_cost_paisa; only those of the form
     * @param  array<string, mixed>  $own  columns of mosque_assets
     *
     * @throws \App\Modules\Assets\Support\AssetRuleException|AssetsException type, gone
     */
    public static function save(Business $business, ?Asset $asset, string $type, array $core, array $own, string $userId, ?string $key = null): Asset
    {
        return DB::transaction(function () use ($business, $asset, $type, $core, $own, $userId, $key) {
            if ($asset === null) {
                in_array($type, MosqueAsset::TYPES, true) || throw new AssetsException('type');

                // The same form twice makes one asset.
                if ($key !== null) {
                    DB::select('select pg_advisory_xact_lock(hashtext(?))', ['mosque_assets.'.$business->getKey().'.'.$key]);

                    if (($old = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($key))->first()) !== null) {
                        return $old;
                    }
                }

                $asset = AssetRegister::create($type, ['ownership' => 'own'] + $core, [], $business, $key);
            } else {
                $asset = Asset::query()->withoutGlobalScope('business')->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
                $asset->isActive() || throw new AssetsException('gone', ['name' => $asset->name]);
                AssetRegister::update($asset, $core, $asset->typeAttributes(), $business);
            }

            $columns = ['came', 'came_by', 'came_on', ...(MosqueAsset::isPlace((string) $asset->asset_type) ? self::PLACE : self::THING)];
            self::write($asset, array_intersect_key($own, array_flip($columns)), $userId);

            return $asset;
        });
    }

    /**
     * The yearly look over the things: how many, where, in what state, seen on that day.
     *
     * @param  array<string, array{pieces: ?int, kept_at: ?string, condition: ?string}>  $rows  asset id =>
     *
     * @throws AssetsException nothing_ticked, not_here
     */
    public static function look(Business $business, string $day, array $rows, string $userId): int
    {
        $rows === [] && throw new AssetsException('nothing_ticked', [], 'rows');

        return DB::transaction(function () use ($business, $day, $rows, $userId) {
            $assets = Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereNotIn('asset_type', MosqueAsset::PLACES)->whereIn('id', array_keys($rows))->orderBy('id')->lockForUpdate()->get();
            $assets->count() === count($rows) || throw new AssetsException('not_here', [], 'rows');

            foreach ($assets as $asset) {
                self::write($asset, $rows[(string) $asset->getKey()] + ['looked_on' => $day, 'looked_by' => $userId], $userId, quiet: true);
            }

            Audit::record('community.mosque.asset.looked', $business, summary: __('mosque_assets.audit.looked', ['count' => Display::number($assets->count()), 'date' => Display::date(\Illuminate\Support\Carbon::parse($day))], 'bn'), business: $business);

            return $assets->count();
        });
    }

    /** Off the list with a reason, or back on it. @throws \App\Modules\Assets\Support\AssetRuleException */
    public static function away(Asset $asset, ?string $reason): void
    {
        $asset->isActive() ? AssetRegister::changeStatus($asset, Asset::ARCHIVED, $reason) : AssetRegister::restore($asset);
    }

    /** Written by mistake: gone, while nothing refers to it. @throws \App\Modules\Assets\Support\AssetRuleException */
    public static function delete(Asset $asset): void
    {
        DB::transaction(function () use ($asset) {
            // The row goes first: M33 keeps an asset that any other table names, and then this comes back too.
            MosqueAsset::query()->withoutGlobalScope('business')->whereKey($asset->getKey())->delete();
            AssetRegister::delete($asset);
        });
    }

    /**
     * Rent or other income of an asset, on the heading of waqf property; the fund is that of the form.
     *
     * @param  array{day: string, paisa: int, account_id: string, words: ?string, key: string}  $data
     *
     * @throws \App\Modules\Vouchers\Support\VoucherException|\App\Modules\Ledger\Support\PostingException
     */
    public static function income(Business $business, Asset $asset, array $data, string $userId): Voucher
    {
        return CategoryVouchers::record($business, 'income', [
            'voucher_date' => $data['day'], 'asset_id' => (string) $asset->getKey(), 'notes' => $data['words'], 'client_uuid' => $data['key'],
            'lines' => [['account_id' => (string) self::heading($business)->getKey(), 'amount_paisa' => $data['paisa'], 'asset_id' => (string) $asset->getKey()]],
            'payments' => [['account_id' => $data['account_id'], 'amount_paisa' => $data['paisa']]],
        ], $userId);
    }

    public static function heading(Business $business): Account
    {
        return SystemAccounts::ensure($business, '4975');
    }

    /** @param array<string, mixed> $values */
    private static function write(Asset $asset, array $values, string $userId, bool $quiet = false): void
    {
        $row = MosqueAsset::query()->withoutGlobalScope('business')->whereKey($asset->getKey())->first() ?? (new MosqueAsset)->forceFill(['asset_id' => $asset->getKey(), 'business_id' => $asset->business_id, 'created_by' => $userId]);
        $new = ! $row->exists;
        $row->forceFill($values);
        $fields = array_values(array_diff(array_keys($row->getDirty()), ['asset_id', 'business_id', 'created_by', 'looked_by']));

        if (! $new && $fields === []) {
            return;
        }

        $row->save();
        $quiet || Audit::record('community.mosque.asset.saved', $asset, summary: __('mosque_assets.audit.saved', ['code' => $asset->code, 'name' => $asset->name], 'bn'), meta: ['fields' => $fields], business: (string) $asset->business_id);
    }
}
