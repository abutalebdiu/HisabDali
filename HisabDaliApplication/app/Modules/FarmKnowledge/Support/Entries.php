<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Models\Crop;
use App\Models\User;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgePhoto;
use App\Modules\FarmKnowledge\Models\KnowledgeTreatment;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M27.03 The only writer of the entries: draft → in check → published → outdated or replaced, or withdrawn.
 *
 * Two people for every version: nobody who wrote in it checks it. A published version is never changed; a new
 * version is written beside it and takes its place when it is checked. Every step locks all versions of the key
 * first; the unique indexes of the table stand behind that. Added by hand (batch 25).
 */
final class Entries
{
    /** Fields that are copied from version to version and compared between them. */
    public const TEXT = ['subject', 'kind', 'animal_kinds', 'name_bn', 'name_en', 'local_names', 'signs', 'looks_like', 'months', 'weather', 'first_steps', 'prevention', 'see_somebody', 'sources'];

    private const TREATMENT = ['is_medicine', 'ingredient', 'group_name', 'dose_from', 'dose_to', 'dose_unit', 'dose_per', 'water_litre', 'water_per', 'times_max', 'gap_days',
        'wait_harvest', 'wait_milk', 'wait_meat', 'wait_eggs', 'safety', 'registered'];

    /**
     * @param  array<string, mixed>  $data  TEXT fields, crop_ids, change_note
     * @param  list<array<string, mixed>>  $treatments
     */
    public static function create(array $data, array $treatments, User $by): KnowledgeEntry
    {
        return DB::transaction(function () use ($data, $treatments, $by) {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('farm_knowledge.key'))");
            $entry = new KnowledgeEntry;
            $entry->forceFill(['key' => self::newKey((string) $data['name_en']), 'version' => 1, 'created_by' => $by->getKey()]);
            self::fill($entry, $data, $treatments, $by);
            Audit::record('platform.farm_knowledge.created', $entry, summary: self::line('created', $entry), business: false);

            return $entry;
        });
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>> $treatments */
    public static function save(KnowledgeEntry $entry, array $data, array $treatments, int $rev, User $by): KnowledgeEntry
    {
        return DB::transaction(function () use ($entry, $data, $treatments, $rev, $by) {
            $entry = self::lock($entry);
            self::must($entry->state === KnowledgeEntry::DRAFT, 'not_draft');
            // Somebody else saved in between: their words are not written over.
            self::must($entry->rev === $rev, 'changed_meanwhile');
            self::fill($entry, $data, $treatments, $by);
            Audit::record('platform.farm_knowledge.updated', $entry, summary: self::line('updated', $entry), business: false);

            return $entry;
        });
    }

    /** What is still missing before it can be checked. @return list<string> keys of farm_knowledge.missing.* */
    public static function missing(KnowledgeEntry $entry): array
    {
        $entry->loadMissing(['crops', 'treatments']);
        $missing = [];

        if ($entry->subject === 'crop' && $entry->crops->isEmpty()) {
            $missing[] = 'crops';
        }
        if ($entry->subject === 'animal' && $entry->animal_kinds === []) {
            $missing[] = 'animals';
        }
        if ($entry->signList() === []) {
            $missing[] = 'signs';
        }
        if (blank($entry->first_steps)) {
            $missing[] = 'first_steps';
        }
        if (blank($entry->see_somebody)) {
            $missing[] = 'see_somebody';
        }
        if ($entry->sources === [] || collect($entry->sources)->contains(fn (array $s) => blank($s['org'] ?? null) || blank($s['title'] ?? null) || blank($s['year'] ?? null))) {
            $missing[] = 'sources';
        }
        if ($entry->version > 1 && blank($entry->change_note)) {
            $missing[] = 'change_note';
        }
        if ($entry->treatments->contains(fn (KnowledgeTreatment $t) => self::missingIn($t, $entry) !== [])) {
            $missing[] = 'treatments';
        }

        return $missing;
    }

    /** Empty fields of a treatment that must be there. @return list<string> */
    public static function missingIn(KnowledgeTreatment $treatment, KnowledgeEntry $entry): array
    {
        $needs = ['ingredient', 'dose_from', 'dose_unit', 'dose_per', 'times_max', 'safety', 'registered'];

        if ($treatment->is_medicine) {
            $needs = ['group_name', ...$needs, ...self::waitsOf($entry)];
        }
        if ($treatment->water_litre !== null) {
            $needs[] = 'water_per';
        }

        return array_values(array_filter($needs, fn (string $field) => $treatment->$field === null || $treatment->$field === ''));
    }

    /** Which days to wait a medicine must name: harvest or catch; milk only for animals that are milked, eggs only for birds. @return list<string> */
    public static function waitsOf(KnowledgeEntry $entry): array
    {
        if ($entry->subject !== 'animal') {
            return ['wait_harvest'];
        }

        $kinds = (array) $entry->animal_kinds;

        return array_values(array_filter([
            array_intersect($kinds, ['cow', 'buffalo', 'goat', 'sheep', 'other']) !== [] ? 'wait_milk' : null,
            'wait_meat',
            array_intersect($kinds, ['hen', 'duck', 'pigeon', 'other']) !== [] ? 'wait_eggs' : null,
        ]));
    }

    public static function send(KnowledgeEntry $entry, User $by): KnowledgeEntry
    {
        $entry = DB::transaction(function () use ($entry, $by) {
            $entry = self::lock($entry);
            self::must($entry->state === KnowledgeEntry::DRAFT, 'not_draft');
            self::must(self::missing($entry) === [], 'missing');
            $entry->forceFill(['state' => KnowledgeEntry::IN_CHECK, 'sent_by' => $by->getKey(), 'sent_at' => now(), 'back_note' => null])->save();
            Audit::record('platform.farm_knowledge.sent', $entry, summary: self::line('sent', $entry), business: false);

            return $entry;
        });
        KnowledgeNotices::sent($entry);

        return $entry;
    }

    /** Back to the writer with a word what to mend; the writer may also take it back. */
    public static function giveBack(KnowledgeEntry $entry, string $note, User $by): KnowledgeEntry
    {
        $entry = DB::transaction(function () use ($entry, $note) {
            $entry = self::lock($entry);
            self::must($entry->state === KnowledgeEntry::IN_CHECK, 'not_in_check');
            $entry->forceFill(['state' => KnowledgeEntry::DRAFT, 'back_note' => $note])->save();
            Audit::record('platform.farm_knowledge.given_back', $entry, summary: self::line('given_back', $entry), meta: ['note' => $note], business: false);

            return $entry;
        });
        KnowledgeNotices::givenBack($entry, $by);

        return $entry;
    }

    /** Checked by a second person, who puts name and post under it. The version shown until now becomes an old one. */
    public static function publish(KnowledgeEntry $entry, string $name, string $post, User $by): KnowledgeEntry
    {
        return DB::transaction(function () use ($entry, $name, $post, $by) {
            $entry = self::lock($entry);
            self::must($entry->state === KnowledgeEntry::IN_CHECK, 'not_in_check');
            self::must(! $entry->wroteIt((string) $by->getKey()), 'own_entry');
            self::must(self::missing($entry) === [], 'missing');
            self::must(filled($name) && filled($post), 'checker');

            KnowledgeEntry::query()->where('key', $entry->key)->whereIn('state', [...KnowledgeEntry::SHOWN, KnowledgeEntry::WITHDRAWN])
                ->update(['state' => KnowledgeEntry::REPLACED, 'updated_at' => now()]);
            $entry->forceFill(['state' => KnowledgeEntry::PUBLISHED, 'published_at' => now(), 'back_note' => null] + self::checked($name, $post, $by))->save();
            Audit::record('platform.farm_knowledge.published', $entry, summary: self::line('published', $entry), meta: ['checker' => $name, 'post' => $post], business: false);

            return $entry;
        });
    }

    /** Looked at again and still right, word for word: a new day to check, nothing else changes. */
    public static function recheck(KnowledgeEntry $entry, string $name, string $post, User $by): KnowledgeEntry
    {
        return DB::transaction(function () use ($entry, $name, $post, $by) {
            $entry = self::lock($entry);
            self::must($entry->isShown(), 'not_shown');
            self::must(! $entry->wroteIt((string) $by->getKey()), 'own_entry');
            self::must(filled($name) && filled($post), 'checker');
            $entry->forceFill(['state' => KnowledgeEntry::PUBLISHED, 'outdated_at' => null] + self::checked($name, $post, $by))->save();
            Audit::record('platform.farm_knowledge.rechecked', $entry, summary: self::line('rechecked', $entry), meta: ['checker' => $name, 'post' => $post], business: false);

            return $entry;
        });
    }

    /** Hidden from the farmers at once. One person is enough: hiding something doubtful never waits. */
    public static function withdraw(KnowledgeEntry $entry, string $reason, User $by): KnowledgeEntry
    {
        return DB::transaction(function () use ($entry, $reason, $by) {
            $entry = self::lock($entry);
            self::must($entry->isShown(), 'not_shown');
            $entry->forceFill(['state' => KnowledgeEntry::WITHDRAWN, 'withdrawn_by' => $by->getKey(), 'withdrawn_at' => now(), 'withdraw_reason' => $reason])->save();
            Audit::record('platform.farm_knowledge.withdrawn', $entry, summary: self::line('withdrawn', $entry), meta: ['reason' => $reason], business: false);

            return $entry;
        });
    }

    /** A copy to write in, beside the version that is shown. When one is being written already, that one comes back. */
    public static function newVersion(KnowledgeEntry $from, User $by): KnowledgeEntry
    {
        return DB::transaction(function () use ($from, $by) {
            $from = self::lock($from);
            self::must($from->isShown() || $from->state === KnowledgeEntry::WITHDRAWN, 'not_shown');
            $open = KnowledgeEntry::query()->where('key', $from->key)->whereIn('state', [KnowledgeEntry::DRAFT, KnowledgeEntry::IN_CHECK])->first();

            if ($open !== null) {
                return $open;
            }

            $new = new KnowledgeEntry;
            $new->forceFill($from->only(self::TEXT) + [
                'key' => $from->key, 'version' => 1 + (int) KnowledgeEntry::query()->where('key', $from->key)->max('version'),
                'search_text' => $from->search_text, 'created_by' => $by->getKey(), 'writers' => [(string) $by->getKey()],
            ])->save();
            $new->crops()->sync($from->crops()->pluck('crops.id')->all());

            foreach ($from->treatments as $t) {
                (new KnowledgeTreatment)->forceFill($t->only([...self::TREATMENT, 'sort']) + ['entry_id' => $new->getKey()])->save();
            }
            foreach ($from->photos as $p) {
                (new KnowledgePhoto)->forceFill($p->only(['sort', 'path', 'caption', 'taken_by', 'right', 'right_note', 'width', 'height', 'created_by']) + ['entry_id' => $new->getKey()])->save();
            }

            Audit::record('platform.farm_knowledge.version_started', $new, summary: self::line('version_started', $new), business: false);

            return $new->refresh();
        });
    }

    /** Only what was never shown can go for good. */
    public static function delete(KnowledgeEntry $entry): void
    {
        $paths = DB::transaction(function () use ($entry) {
            $entry = self::lock($entry);
            self::must($entry->state === KnowledgeEntry::DRAFT, 'not_draft');
            $paths = $entry->photos()->pluck('path')->all();
            Audit::record('platform.farm_knowledge.deleted', $entry, summary: self::line('deleted', $entry), business: false);
            $entry->delete();

            return $paths;
        });
        KnowledgePhotos::sweep($paths);
    }

    /** @param array{caption: ?string, taken_by: string, right: string, right_note: ?string} $data */
    public static function addPhoto(KnowledgeEntry $entry, UploadedFile $file, array $data, User $by): KnowledgePhoto
    {
        self::must($entry->state === KnowledgeEntry::DRAFT, 'not_draft', 'photo');
        $stored = KnowledgePhotos::store($file);

        try {
            return DB::transaction(function () use ($entry, $stored, $data, $by) {
                $entry = self::lock($entry);
                self::must($entry->state === KnowledgeEntry::DRAFT, 'not_draft', 'photo');
                self::must($entry->photos()->count() < (int) KnowledgeSettings::get('photos_max'), 'photos_max', 'photo');
                $photo = (new KnowledgePhoto)->forceFill($stored + array_intersect_key($data, array_flip(['caption', 'taken_by', 'right', 'right_note']))
                    + ['entry_id' => $entry->getKey(), 'sort' => 1 + (int) $entry->photos()->max('sort'), 'created_by' => $by->getKey()]);
                $photo->save();
                self::touched($entry, $by);

                return $photo;
            });
        } catch (\Throwable $e) {
            KnowledgePhotos::sweep([$stored['path']]);
            throw $e;
        }
    }

    public static function removePhoto(KnowledgeEntry $entry, string $photoId, User $by): void
    {
        $path = DB::transaction(function () use ($entry, $photoId, $by) {
            $entry = self::lock($entry);
            self::must($entry->state === KnowledgeEntry::DRAFT, 'not_draft', 'photo');
            $photo = $entry->photos()->whereKey($photoId)->first();
            abort_if($photo === null, 404);
            $photo->delete();
            self::touched($entry, $by);

            return $photo->path;
        });
        KnowledgePhotos::sweep([$path]);
    }

    /** Every morning: what is past its day is marked and loses its doses; the admins hear of that and of what comes near, once each. */
    public static function run(): void
    {
        $today = KnowledgeEntry::today();
        $over = [];

        foreach (KnowledgeEntry::query()->where('state', KnowledgeEntry::PUBLISHED)->where('check_again_on', '<', $today)->pluck('id') as $id) {
            DB::transaction(function () use ($id, $today, &$over) {
                $entry = KnowledgeEntry::query()->whereKey($id)->lockForUpdate()->first();

                if ($entry === null || $entry->state !== KnowledgeEntry::PUBLISHED || $entry->check_again_on->toDateString() >= $today) {
                    return;
                }

                $entry->forceFill(['state' => KnowledgeEntry::OUTDATED, 'outdated_at' => now()])->save();
                Audit::record('platform.farm_knowledge.outdated', $entry, summary: self::line('outdated', $entry), business: false, actorType: 'system');
                $over[] = $entry;
            });
        }

        $soon = KnowledgeEntry::query()->where('state', KnowledgeEntry::PUBLISHED)->whereNull('told_at')
            ->whereBetween('check_again_on', [$today, now('Asia/Dhaka')->addDays((int) KnowledgeSettings::get('remind_days'))->toDateString()])->get();
        KnowledgeEntry::query()->whereKey($soon->modelKeys())->update(['told_at' => now()]);

        $over === [] || KnowledgeNotices::toCheck('outdated', count($over));
        $soon->isEmpty() || KnowledgeNotices::toCheck('soon', $soon->count());
        Reports::purge();
    }

    /** Which parts differ between two versions, for the list of versions. @return list<string> */
    public static function changedFields(KnowledgeEntry $new, KnowledgeEntry $old): array
    {
        $changed = array_values(array_filter(self::TEXT, fn (string $f) => ($new->$f ?: null) != ($old->$f ?: null)));
        $crops = fn (KnowledgeEntry $e) => $e->crops->modelKeys();
        $treatments = fn (KnowledgeEntry $e) => $e->treatments->map(fn (KnowledgeTreatment $t) => $t->only(self::TREATMENT))->all();
        $photos = fn (KnowledgeEntry $e) => $e->photos->map(fn (KnowledgePhoto $p) => $p->only(['path', 'caption', 'taken_by', 'right']))->all();

        foreach (['crops' => $crops, 'treatments' => $treatments, 'photos' => $photos] as $name => $of) {
            if ($of($new) != $of($old)) {
                $changed[] = $name;
            }
        }

        return $changed;
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>> $treatments */
    private static function fill(KnowledgeEntry $entry, array $data, array $treatments, User $by): void
    {
        $subject = (string) $data['subject'];
        $crops = $subject === 'crop' ? Crop::query()->with('varieties')->findMany((array) ($data['crop_ids'] ?? [])) : Crop::query()->whereRaw('false')->get();
        $data['animal_kinds'] = $subject === 'animal' ? array_values((array) ($data['animal_kinds'] ?? [])) : [];
        $data['signs'] = array_filter(array_intersect_key((array) ($data['signs'] ?? []), array_flip(KnowledgeEntry::PARTS[$subject])), filled(...));

        $entry->forceFill(array_intersect_key($data, array_flip([...self::TEXT, 'change_note'])));
        // An empty list would be kept as [] where the table wants {}.
        $entry->setAttribute('signs', $data['signs'] === [] ? new \stdClass : $data['signs']);
        $entry->forceFill(['search_text' => SearchText::of(implode(' ', [
            $entry->name_bn, $entry->name_en, $entry->local_names, implode(' ', $data['signs']),
            $crops->map(fn (Crop $c) => $c->name_bn.' '.$c->name_en)->join(' '),
            collect($data['animal_kinds'])->map(fn (string $k) => __('farm_knowledge.animals.'.$k, [], 'bn').' '.__('farm_knowledge.animals.'.$k, [], 'en'))->join(' '),
        ]))]);
        self::touched($entry, $by);

        $entry->crops()->sync($crops->modelKeys());
        $entry->treatments()->delete();

        foreach (array_values($treatments) as $i => $row) {
            (new KnowledgeTreatment)->forceFill(array_intersect_key($row, array_flip(self::TREATMENT)) + ['entry_id' => $entry->getKey(), 'sort' => $i])->save();
        }

        $entry->refresh();
    }

    private static function touched(KnowledgeEntry $entry, User $by): void
    {
        $entry->forceFill(['rev' => $entry->exists ? $entry->rev + 1 : 1, 'writers' => array_values(array_unique([...(array) $entry->writers, (string) $by->getKey()]))])->save();
    }

    /** @return array<string, mixed> */
    private static function checked(string $name, string $post, User $by): array
    {
        return ['checked_by' => $by->getKey(), 'checker_name' => $name, 'checker_post' => $post, 'checked_at' => now(), 'told_at' => null,
            'check_again_on' => now('Asia/Dhaka')->addMonthsNoOverflow((int) KnowledgeSettings::get('check_months'))->toDateString()];
    }

    private static function lock(KnowledgeEntry $entry): KnowledgeEntry
    {
        $rows = KnowledgeEntry::query()->where('key', $entry->key)->orderBy('version')->lockForUpdate()->get();

        return $rows->firstWhere('id', $entry->getKey()) ?? throw new KnowledgeException('gone');
    }

    private static function must(bool $ok, string $reason, string $field = 'state'): void
    {
        $ok || throw new KnowledgeException($reason, [], $field);
    }

    private static function newKey(string $name): string
    {
        $base = rtrim(mb_substr(Str::slug($name) ?: 'entry', 0, 50), '-');
        $key = $base;

        for ($i = 2; KnowledgeEntry::query()->where('key', $key)->exists(); $i++) {
            $key = $base.'-'.$i;
        }

        return $key;
    }

    private static function line(string $event, KnowledgeEntry $entry): string
    {
        return (string) __('farm_knowledge.audit.'.$event, ['name' => $entry->name_bn, 'version' => (string) $entry->version], 'bn');
    }
}
