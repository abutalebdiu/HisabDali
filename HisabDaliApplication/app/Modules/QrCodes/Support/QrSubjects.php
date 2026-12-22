<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Lots\Models\Lot;
use App\Modules\QrCodes\Models\QrCode;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * M35.01 The records a code can be for, and who may see them in the panel.
 * A plot of land gets none: its place is exact and never public. Added by
 * hand (batch 18).
 */
final class QrSubjects
{
    /** To see the codes of a kind, somebody must also be allowed to see the record itself. */
    private const VIEW = [QrCode::BUSINESS => 'core.business.profile.view', QrCode::ASSET => 'core.asset.asset.view', QrCode::LOT => 'core.inventory.lot.view'];

    /** Kinds the signed-in person may see. @return list<string> */
    public static function kinds(): array
    {
        return array_values(array_filter(QrCode::KINDS, self::maySee(...)));
    }

    public static function maySee(string $kind): bool
    {
        return isset(self::VIEW[$kind]) && Access::allows(self::VIEW[$kind]);
    }

    /** The record of this business, or null. */
    public static function find(string $businessId, string $kind, string $id): Business|Asset|Lot|null
    {
        return match ($kind) {
            QrCode::BUSINESS => $id === $businessId ? Business::query()->find($id) : null,
            QrCode::ASSET => Asset::withoutGlobalScope('business')->where('business_id', $businessId)->where('asset_type', '!=', 'land')->find($id),
            QrCode::LOT => Lot::withoutGlobalScope('business')->where('business_id', $businessId)->with('item')->find($id),
            default => null,
        };
    }

    public static function of(QrCode $code): Business|Asset|Lot|null
    {
        return self::find((string) $code->business_id, $code->kind, (string) $code->subject_id);
    }

    /** Which kind of code a record can have; null when none. */
    public static function kindOf(Model $record): ?string
    {
        return match (true) {
            $record instanceof Business => QrCode::BUSINESS,
            $record instanceof Asset => $record->isLand() ? null : QrCode::ASSET,
            $record instanceof Lot => QrCode::LOT,
            default => null,
        };
    }

    /** Is the record itself still in use? A lot that is sold out is: its goods are with the buyers. */
    public static function isOpen(Business|Asset|Lot|null $record): bool
    {
        return match (true) {
            $record instanceof Business => $record->status === 'active',
            $record instanceof Asset => $record->isActive(),
            $record instanceof Lot => ! $record->isVoid(),
            default => false,
        };
    }

    /**
     * Name, own code and page of the records of these codes, one query a kind.
     *
     * @param  Collection<int, QrCode>  $codes
     * @return array<string, array{name: string, code: string, url: ?string}> by code id
     */
    public static function labels(Collection $codes): array
    {
        $ids = fn (string $kind) => $codes->where('kind', $kind)->pluck('subject_id')->unique()->all();
        $rows = [
            QrCode::BUSINESS => Business::query()->whereIn('id', $ids(QrCode::BUSINESS))->get()->keyBy('id'),
            QrCode::ASSET => Asset::withoutGlobalScope('business')->whereIn('id', $ids(QrCode::ASSET))->get()->keyBy('id'),
            QrCode::LOT => Lot::withoutGlobalScope('business')->whereIn('id', $ids(QrCode::LOT))->with('item')->get()->keyBy('id'),
        ];

        return $codes->mapWithKeys(function (QrCode $code) use ($rows) {
            $record = $rows[$code->kind]->get($code->subject_id);

            return [(string) $code->getKey() => self::label($record !== null && (string) ($record instanceof Business ? $record->id : $record->business_id) === (string) $code->business_id ? $record : null)];
        })->all();
    }

    /** @return array{name: string, code: string, url: ?string} */
    public static function label(Business|Asset|Lot|null $record): array
    {
        return match (true) {
            $record instanceof Business => ['name' => (string) $record->name, 'code' => '', 'url' => route('panel.business.show')],
            $record instanceof Asset => ['name' => (string) $record->name, 'code' => (string) $record->code, 'url' => route('panel.assets.show', $record)],
            $record instanceof Lot => ['name' => (string) $record->item?->name, 'code' => (string) $record->lot_no, 'url' => route('panel.lots.show', $record)],
            default => ['name' => (string) __('qr_codes.gone'), 'code' => '', 'url' => null],
        };
    }

    /** Records in use without a code: what can still get one. */
    public static function without(string $businessId, string $kind, string $search = ''): Builder
    {
        $have = QrCode::withoutGlobalScope('business')->where('business_id', $businessId)->where('kind', $kind)->where('state', '!=', QrCode::REPLACED)->select('subject_id');

        return match ($kind) {
            QrCode::ASSET => Asset::query()->active()->where('asset_type', '!=', 'land')->whereNotIn('id', $have)->search($search)->orderBy('asset_type')->orderBy('code'),
            QrCode::LOT => Lot::query()->where('status', Lot::OPEN)->whereNotIn('lots.id', $have)->search($search)->with('item')->orderByDesc('lot_date')->orderByDesc('lot_no'),
            default => Business::query()->whereKey($businessId)->whereNotIn('id', $have),
        };
    }

    /** Codes whose number, or whose record's name or own code, has these words. */
    public static function search(Builder $query, string $term, string $businessId): Builder
    {
        if ($term === '') {
            return $query;
        }

        $digits = (string) preg_replace('/\D/', '', (string) BanglaInput::digits($term));

        return $query->where(function (Builder $q) use ($term, $digits, $businessId) {
            $q->when($digits !== '', fn (Builder $n) => $n->orWhere('number', 'like', '%'.$digits.'%'))
                ->orWhere(fn (Builder $a) => $a->where('kind', QrCode::ASSET)->whereIn('subject_id', Asset::withoutGlobalScope('business')->where('business_id', $businessId)->search($term)->select('id')))
                ->orWhere(fn (Builder $l) => $l->where('kind', QrCode::LOT)->whereIn('subject_id', Lot::withoutGlobalScope('business')->where('business_id', $businessId)->search($term)->select('lots.id')))
                ->orWhere(fn (Builder $b) => $b->where('kind', QrCode::BUSINESS)->whereIn('subject_id', Business::query()->whereKey($businessId)
                    ->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%'])->select('id')));
        });
    }
}
