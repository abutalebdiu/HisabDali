<?php

namespace App\Modules\Documents\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Models\EntityType;
use App\Models\Membership;
use App\Modules\Documents\Models\DocumentType;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M34.03 The catalog of document types, read once per request: names,
 * which types a record is offered, which ones have an end date and when to
 * remind. Added by hand (batch 11).
 *
 * The table document_types is the source. Types an admin adds on the older
 * "Entity types" page (entity_types 'document', M31.06) and that are not in
 * the table are offered too, as plain types with no end date. A key nobody
 * knows any more still shows its lang name or the key, so no stored paper
 * ever loses its label.
 *
 * owner_kinds and business_types only decide what the form offers; any
 * active type is accepted when saving, so links from other modules (the
 * plot's paper checklist, seller licences) always work.
 */
final class DocumentTypes
{
    /** Kinds of owner a type can be for (document_types.owner_kinds). */
    public const OWNER_KINDS = ['business', 'land', 'vehicle', 'asset', 'party', 'staff', 'traveller'];

    /** @var Collection<string, DocumentType>|null */
    private static ?Collection $all = null;

    /** @return Collection<string, DocumentType> every type, archived ones too, keyed by key */
    public static function all(): Collection
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $types = new Collection;

        try {
            $types = DocumentType::query()->orderBy('sort')->orderBy('name_bn')->get()->keyBy('key');
        } catch (Throwable) {
            // Not migrated yet: the entity types and the lang names below.
        }

        try {
            foreach (EntityType::query()->platform()->where('entity', 'document')->orderBy('sort')->get() as $row) {
                if (! $types->has($row->type_key)) {
                    $types->put($row->type_key, (new DocumentType)->forceFill([
                        'key' => $row->type_key, 'name_bn' => $row->name_bn, 'name_en' => $row->name_en,
                        'has_expiry' => false, 'status' => $row->isRetired() ? DocumentType::ARCHIVED : DocumentType::ACTIVE,
                    ]));
                }
            }
        } catch (Throwable) {
            // entity_types not migrated.
        }

        return self::$all = $types;
    }

    public static function flush(): void
    {
        self::$all = null;
    }

    public static function find(?string $key): ?DocumentType
    {
        return $key === null ? null : self::all()->get($key);
    }

    /** Name of a type in a language (the page's when not given). */
    public static function label(string $kind, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($type = self::find($kind)) {
            return $type->label($locale);
        }

        $key = 'documents.kinds.'.$kind;
        $name = __($key, [], $locale);

        return is_string($name) && $name !== $key ? $name : $kind;
    }

    /**
     * Every type a paper may have now, with "photo" last.
     *
     * @return array<string, string> key => label
     */
    public static function options(): array
    {
        $kinds = self::all()->filter(fn (DocumentType $t) => $t->isActive())->map(fn (DocumentType $t) => $t->label())->all();

        if ($kinds === []) {
            $kinds = (array) __('documents.kinds');
        }

        unset($kinds[Document::PHOTO]);
        $kinds[Document::PHOTO] = __('documents.kinds.photo');

        return $kinds;
    }

    /**
     * The types offered on a form: those for this record and business type,
     * "other", the photo, and the type the paper already has.
     *
     * @return array<string, string>
     */
    public static function offered(?Model $owner, ?Business $business, ?string $current = null): array
    {
        $kind = $owner === null ? null : self::ownerKind($owner);
        $keep = array_filter(['other', Document::PHOTO, $current]);

        $out = array_filter(self::options(), function (string $key) use ($kind, $business, $keep) {
            $type = self::find($key);

            // Batch 27 (M44.02): a traveller is offered papers of travellers only, no lease or rent agreement.
            if ($kind === 'traveller' && ! in_array('traveller', (array) $type?->owner_kinds, true)) {
                return in_array($key, $keep, true);
            }

            return in_array($key, $keep, true) || $type === null || ($type->isForOwner($kind) && $type->isForBusinessType($business?->type));
        }, ARRAY_FILTER_USE_KEY);

        // An archived type stays on the papers that have it.
        if ($current !== null && $current !== '' && ! isset($out[$current])) {
            $out = [$current => self::label($current)] + $out;
        }

        return $out;
    }

    /** business, land, vehicle, asset, party, staff or traveller; null for any other record. */
    public static function ownerKind(Model $owner): ?string
    {
        return match (true) {
            $owner instanceof Asset => $owner->isLand() ? 'land' : ($owner->asset_type === 'vehicle' ? 'vehicle' : 'asset'),
            $owner instanceof Business => 'business',
            $owner instanceof Party => 'party',
            $owner instanceof Membership => 'staff',
            $owner instanceof \App\Modules\Travellers\Models\Traveller => 'traveller',
            default => null,
        };
    }

    /** Types whose papers have an end date. @return list<string> */
    public static function expiring(): array
    {
        return self::all()->filter(fn (DocumentType $t) => $t->has_expiry)->keys()->map(fn ($k) => (string) $k)->values()->all();
    }

    /** The type's own reminder days, [] when it has none. @return list<int> */
    public static function remindDays(string $kind): array
    {
        return self::find($kind)?->remindDays() ?? [];
    }

    /**
     * What the form's script needs per type: end date or not, usual months,
     * number or not, and the note.
     *
     * @param  array<string, string>  $kinds
     * @return array<string, array{expiry: bool, months: ?int, number: bool, note: string}>
     */
    public static function hints(array $kinds): array
    {
        $out = [];

        foreach (array_keys($kinds) as $key) {
            if ($type = self::find((string) $key)) {
                $out[$key] = ['expiry' => (bool) $type->has_expiry, 'months' => $type->validity_months, 'number' => (bool) $type->asks_number, 'note' => $type->note()];
            }
        }

        return $out;
    }
}
