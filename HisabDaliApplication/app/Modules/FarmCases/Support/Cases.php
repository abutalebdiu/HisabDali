<?php

namespace App\Modules\FarmCases\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Operation;
use App\Models\PlatformAdmin;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Models\FarmCaseEntry;
use App\Modules\FarmCases\Models\FarmCaseMessage;
use App\Modules\FarmCases\Models\FarmCasePhoto;
use App\Modules\FarmKnowledge\Support\Knowledge;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M27.04 Questions of farmers to an expert: the only writer of farm_cases,
 * their messages, entries and pictures (the nightly steps are CaseJobs).
 *
 *     sent -> taken -> answered -> closed (the farmer, or by itself)
 *             taken -> asked_back -> taken (the farmer wrote back)
 *     sent, taken, asked_back -> withdrawn (the farmer)
 *
 *  - One expert at a time: take() locks the row. Nobody answers a question
 *    of a business they belong to.
 *  - An expert's words never hold a dose (CaseWords): medicine comes out of
 *    checked entries linked to the answer.
 *  - Kept of the place: district and upazila. Mobile numbers are cut out of
 *    what is written, and the expert sees nobody's name but the business's.
 *  - Every step locks the case first; a form sent twice does it once.
 *
 * Added by hand (batch 25).
 */
final class Cases
{
    /** New questions are taken: the admin's switch, and somebody holds the role of the farm expert. */
    public static function taking(): bool
    {
        return self::closedReason() === null;
    }

    /** Why no new questions are taken (a word of lang farm_cases.errors), or null when they are. */
    public static function closedReason(): ?string
    {
        return ! self::hasExpert() ? 'closed_now' : (CaseSettings::get('open') ? null : 'paused');
    }

    public static function hasExpert(): bool
    {
        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->whereNotNull('user_id')->whereJsonContains('roles', 'agronomist')->exists();
    }

    /** Why this business cannot send one now; null when it can. */
    public static function whyNot(string $businessId): ?CaseException
    {
        if (($closed = self::closedReason()) !== null) {
            return new CaseException($closed);
        }

        $most = (int) CaseSettings::get('open_max');
        if (FarmCase::everywhere()->where('business_id', $businessId)->whereIn('state', FarmCase::OPEN)->count() >= $most) {
            return new CaseException('open_max', ['count' => Display::number($most)]);
        }

        $most = (int) CaseSettings::get('per_month');
        $month = CarbonImmutable::now('Asia/Dhaka')->startOfMonth()->utc();

        return FarmCase::everywhere()->where('business_id', $businessId)->where('sent_at', '>=', $month)->count() >= $most
            ? new CaseException('per_month', ['count' => Display::number($most)]) : null;
    }

    /** What the form starts with when it is opened from a look at a plant (M27.01). @return array<string, mixed> */
    public static function openFrom(CropPhoto $look): array
    {
        return ['crop_photo_id' => (string) $look->getKey(), 'crop_id' => (string) $look->crop_id, 'operation_id' => $look->operation_id, 'plant_part' => $look->plant_part, 'began_days' => $look->began_days, 'question' => $look->words];
    }

    /**
     * @param  array{crop_id: string, operation_id: ?string, crop_photo_id: ?string, plant_part: ?string, began_days: ?int, question: string, tried: ?string, form_key: string}  $data
     * @param  list<UploadedFile>  $files
     */
    public static function send(Business $business, string $userId, array $data, array $files): FarmCase
    {
        $id = (string) $business->getKey();

        if (($old = self::sent($id, $data['form_key'])) !== null) {
            return $old;
        }
        if (($no = self::whyNot($id)) !== null) {
            throw $no;
        }

        $look = $data['crop_photo_id'] === null ? null : CropPhoto::everywhere()->where('business_id', $id)->find($data['crop_photo_id']);
        $cycle = $data['operation_id'] === null ? null : Operation::query()->withoutGlobalScope('business')->where('business_id', $id)->where('operation_type', Operation::CROP_CYCLE)->find($data['operation_id']);

        return self::withPictures($id, $files, $look, function (array $photos) use ($business, $id, $userId, $data, $look, $cycle) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['farm_cases:'.$id]);

            if (($old = self::sent($id, $data['form_key'])) !== null) {
                return [$old, false];
            }
            if (($no = self::whyNot($id)) !== null) {
                throw $no;
            }

            $case = new FarmCase;
            $case->forceFill([
                'number' => self::nextNumber(), 'business_id' => $id, 'user_id' => $userId, 'crop_id' => $cycle->crop_id ?? $data['crop_id'], 'operation_id' => $cycle?->getKey(), 'crop_photo_id' => $look?->getKey(),
                'plant_part' => $data['plant_part'], 'began_days' => $data['began_days'], 'tried' => self::orNull(CaseWords::withoutContacts($data['tried'])),
                'sent_at' => now(), 'due_at' => self::due(), 'last_at' => now(), 'form_key' => $data['form_key'],
            ] + self::facts($business, $cycle))->save();
            $message = self::write($case, FarmCaseMessage::FARMER, FarmCaseMessage::QUESTION, $data['question'], $userId, null);
            self::attach($message, $photos);
            self::log('agri', 'sent', $case);
            DB::afterCommit(fn () => CaseNotices::experts($case, 'sent'));

            return [$case, true];
        });
    }

    // ------------------------------------------------------------- the farmer

    /** Something more, or the answer to what the expert asked. @param list<UploadedFile> $files */
    public static function reply(FarmCase $case, string $userId, string $body, array $files, ?string $formKey): FarmCase
    {
        return self::withPictures((string) $case->business_id, $files, null, fn (array $photos) => self::step($case, $formKey, function (FarmCase $row) use ($userId, $body, $photos, $formKey) {
            self::refuse($row->hasEnded(), 'ended');
            self::roomFor($row, $photos);
            self::attach(self::write($row, FarmCaseMessage::FARMER, FarmCaseMessage::REPLY, $body, $userId, $formKey), $photos);

            // The expert's turn again; one that nobody took yet keeps its day.
            if (in_array($row->state, [FarmCase::ASKED_BACK, FarmCase::ANSWERED], true)) {
                $row->forceFill(['state' => $row->expert_id === null ? FarmCase::SENT : FarmCase::TAKEN, 'due_at' => self::due(), 'late_told_at' => null])->save();
            }

            DB::afterCommit(fn () => CaseNotices::experts($row, 'replied'));
        }));
    }

    /** The farmer ends an answered question, or says later whether it helped when it ended by itself. */
    public static function close(FarmCase $case, string $helped): FarmCase
    {
        return self::under($case, function (FarmCase $row) use ($helped) {
            self::refuse(! ($row->state === FarmCase::ANSWERED || ($row->state === FarmCase::CLOSED && $row->helped === null)), 'not_answered', 'helped');
            $row->forceFill(['helped' => $helped] + ($row->state === FarmCase::CLOSED ? [] : ['state' => FarmCase::CLOSED, 'closed_at' => now(), 'closed_by' => FarmCaseMessage::FARMER, 'due_at' => null, 'last_at' => now()]))->save();
            self::log('agri', 'closed', $row, ['helped' => $helped]);
        });
    }

    public static function withdraw(FarmCase $case): FarmCase
    {
        return self::under($case, function (FarmCase $row) {
            self::refuse(! $row->isOpen(), 'too_late');
            $row->forceFill(['state' => FarmCase::WITHDRAWN, 'closed_at' => now(), 'closed_by' => FarmCaseMessage::FARMER, 'due_at' => null, 'last_at' => now()])->save();
            self::log('agri', 'withdrawn', $row);
        });
    }

    /** What came of it, once. */
    public static function outcome(FarmCase $case, string $words): FarmCase
    {
        return self::under($case, function (FarmCase $row) use ($words) {
            self::refuse($row->state !== FarmCase::CLOSED || $row->outcome !== null, 'outcome_done', 'outcome');
            $row->forceFill(['outcome' => CaseWords::withoutContacts($words), 'outcome_at' => now()])->save();
        });
    }

    // ------------------------------------------------------------- the expert

    /** One expert at a time; the second one who presses hears so. */
    public static function take(FarmCase $case, string $expertId): FarmCase
    {
        return self::under($case, function (FarmCase $row) use ($expertId) {
            if ((string) $row->expert_id === $expertId) {
                return;
            }

            self::refuse($row->hasEnded(), 'ended');
            self::refuse($row->state !== FarmCase::SENT, 'taken');
            self::notOwn($row, $expertId);
            $row->forceFill(['state' => FarmCase::TAKEN, 'expert_id' => $expertId])->save();
            self::log('admin', 'taken', $row);
        });
    }

    /**
     * An answer, a question back, or a note among experts.
     *
     * @param  list<string>  $keys  stable keys of checked entries
     * @param  list<UploadedFile>  $files
     */
    public static function speak(FarmCase $case, string $expertId, string $kind, string $body, array $keys, array $files, bool $seeSomebody, ?string $formKey): FarmCase
    {
        return self::withPictures((string) $case->business_id, $files, null, fn (array $photos) => self::step($case, $formKey, function (FarmCase $row) use ($expertId, $kind, $body, $keys, $photos, $seeSomebody, $formKey) {
            if ($kind === FarmCaseMessage::NOTE) {
                self::write($row, FarmCaseMessage::EXPERT, $kind, $body, $expertId, $formKey);

                return;
            }

            self::refuse($row->hasEnded(), 'ended');
            self::refuse((string) $row->expert_id !== $expertId, 'not_yours');
            self::refuse(CaseWords::hasDose($body), 'dose');
            self::roomFor($row, $photos);
            $message = self::write($row, FarmCaseMessage::EXPERT, $kind, $body, $expertId, $formKey);

            foreach ($kind === FarmCaseMessage::ANSWER ? array_values(array_unique($keys)) : [] as $i => $key) {
                $entry = Knowledge::byKey($key, (string) $row->crop_id) ?? throw new CaseException('entry_gone', field: 'entries');
                (new FarmCaseEntry)->forceFill(['farm_case_message_id' => $message->getKey(), 'position' => $i + 1, 'entry_key' => $key, 'name' => $entry->name_bn])->save();
            }

            self::attach($message, $photos);
            $row->forceFill(['state' => $kind === FarmCaseMessage::ANSWER ? FarmCase::ANSWERED : FarmCase::ASKED_BACK, 'due_at' => null, 'late_told_at' => null, 'see_somebody' => $seeSomebody]
                + ($kind === FarmCaseMessage::ANSWER ? ['answered_at' => now()] : []))->save();
            self::log('admin', $kind === FarmCaseMessage::ANSWER ? 'answered' : 'asked_back', $row, ['entries' => count($keys)]);
            DB::afterCommit(fn () => CaseNotices::farm($row, $kind === FarmCaseMessage::ANSWER ? 'answered' : 'asked_back'));
        }));
    }

    /** To another expert, or back to those that wait (null). */
    public static function hand(FarmCase $case, string $byId, ?string $toId, string $note): FarmCase
    {
        return self::under($case, function (FarmCase $row) use ($byId, $toId, $note) {
            self::refuse($row->hasEnded(), 'ended', 'to');
            self::refuse((string) $row->expert_id !== $byId, 'not_yours', 'to');
            self::refuse($toId === $byId || ($toId !== null && ! array_key_exists($toId, CaseNotices::who())), 'no_expert', 'to');

            if ($toId === null) {
                self::refuse($row->state !== FarmCase::TAKEN, 'not_back', 'to');
            } else {
                self::notOwn($row, $toId, 'to');
            }

            if ($note !== '') {
                self::write($row, FarmCaseMessage::EXPERT, FarmCaseMessage::NOTE, $note, $byId, null);
            }

            $row->forceFill(['expert_id' => $toId] + ($toId === null ? ['state' => FarmCase::SENT] : []))->save();
            self::log('admin', 'handed', $row);
            DB::afterCommit(fn () => CaseNotices::experts($row, 'handed'));
        });
    }

    // ------------------------------------------------------------------ shared

    /** The account of this person is deleted: questions of their closed businesses go whole, and their name from the others. */
    public static function forget(string $userId): void
    {
        FarmCase::everywhere()->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->lazyById(100)->each(function (FarmCase $case) {
                self::dropPhotos($case);
                $case->delete();
            });
        FarmCase::everywhere()->where('user_id', $userId)->update(['user_id' => null]);
        FarmCaseMessage::query()->where('user_id', $userId)->where('side', FarmCaseMessage::FARMER)->update(['user_id' => null]);
    }

    /** The rows now, the files when that is settled. */
    public static function dropPhotos(FarmCase $case): void
    {
        $paths = FarmCasePhoto::query()->where('farm_case_id', $case->getKey())->pluck('path')->all();
        FarmCasePhoto::query()->where('farm_case_id', $case->getKey())->delete();
        DB::afterCommit(fn () => PlantPictures::remove($paths));
    }

    /** @param Closure(FarmCase): void $do */
    public static function under(FarmCase $case, Closure $do): FarmCase
    {
        return DB::transaction(function () use ($case, $do) {
            $row = FarmCase::everywhere()->lockForUpdate()->findOrFail($case->getKey());
            $do($row);

            return $row;
        });
    }

    /** @param array<string, mixed> $meta */
    public static function log(string $side, string $what, FarmCase $case, array $meta = []): void
    {
        Audit::record($side.'.farm_case.'.$what, $case, summary: __('farm_cases.audit.'.$what, ['number' => $case->number], 'bn'), meta: $meta,
            business: $side === 'agri' ? (string) $case->business_id : false);
    }

    // ------------------------------------------------------------------ inside

    /** A step with a message: the same form twice does it once. @param Closure(FarmCase): void $do @return array{0: FarmCase, 1: bool} */
    private static function step(FarmCase $case, ?string $formKey, Closure $do): array
    {
        $new = true;
        $row = self::under($case, function (FarmCase $row) use ($formKey, $do, &$new) {
            if ($formKey !== null && FarmCaseMessage::query()->where('farm_case_id', $row->getKey())->where('form_key', $formKey)->exists()) {
                $new = false;

                return;
            }

            $do($row);
        });

        return [$row, $new];
    }

    /**
     * Draws and keeps the pictures first (and copies those of the look), runs
     * the step in a transaction, and takes the files away again when it
     * failed or was done before.
     *
     * @param  list<UploadedFile>  $files
     * @param  Closure(list<array{path: string, size: int}>): array{0: FarmCase, 1: bool}  $do
     */
    private static function withPictures(string $businessId, array $files, ?CropPhoto $look, Closure $do): FarmCase
    {
        $most = (int) CaseSettings::get('photos');
        $drawn = [];

        foreach ($look === null ? [] : $look->files()->get() as $file) {
            if (($bytes = PlantPictures::bytes((string) $file->path)) !== null) {
                $drawn[] = ['bytes' => $bytes];
            }
        }

        $new = PlantPictures::draw($files, $most) ?? throw new CaseException('unreadable', field: 'photos');
        self::refuse(count($drawn) + count($new) > $most, 'too_many', 'photos', ['count' => Display::number($most)]);
        $drawn = [...$drawn, ...$new];
        $paths = PlantPictures::put($drawn, 'businesses/'.$businessId.'/farm_cases') ?? throw new CaseException('not_kept', field: 'photos');

        try {
            [$case, $kept] = DB::transaction(fn () => $do(array_map(fn (string $path, array $one) => ['path' => $path, 'size' => strlen($one['bytes'])], $paths, $drawn)));
        } catch (Throwable $e) {
            PlantPictures::remove($paths);
            throw $e;
        }

        $kept || PlantPictures::remove($paths);

        return $case;
    }

    private static function write(FarmCase $case, string $side, string $kind, string $body, string $userId, ?string $formKey): FarmCaseMessage
    {
        $message = new FarmCaseMessage;
        $message->forceFill([
            'farm_case_id' => $case->getKey(), 'no' => $case->last_no + 1, 'side' => $side, 'kind' => $kind, 'body' => self::orNull(CaseWords::withoutContacts($body)),
            'user_id' => $userId, 'form_key' => $formKey, 'created_at' => now(),
        ])->save();
        // A note among experts is no news for the days without a word.
        $case->forceFill(['last_no' => $message->no] + ($kind === FarmCaseMessage::NOTE ? [] : ['last_at' => now()]))->save();

        return $message;
    }

    /** @param list<array{path: string, size: int}> $photos */
    private static function attach(FarmCaseMessage $message, array $photos): void
    {
        foreach ($photos as $photo) {
            (new FarmCasePhoto)->forceFill(['farm_case_id' => $message->farm_case_id, 'farm_case_message_id' => $message->getKey(), 'path' => $photo['path'], 'size_bytes' => $photo['size'], 'created_at' => now()])->save();
        }
    }

    /** @param list<array{path: string, size: int}> $photos */
    private static function roomFor(FarmCase $case, array $photos): void
    {
        $most = (int) CaseSettings::get('photos_all');
        self::refuse($photos !== [] && $case->photos()->count() + count($photos) > $most, 'too_many', 'photos', ['count' => Display::number($most)]);
    }

    /** Area, age of the crop and place (district and upazila only) of the plot, else of the business. @return array<string, mixed> */
    private static function facts(Business $business, ?Operation $cycle): array
    {
        $plot = $cycle?->asset_id === null ? null : Asset::query()->withoutGlobalScope('business')->with(['district', 'upazila'])->find($cycle->asset_id);
        $days = $cycle?->starts_on === null ? null : (int) $cycle->starts_on->copy()->startOfDay()->diffInDays(CarbonImmutable::parse(now('Asia/Dhaka')->toDateString()), false);
        $own = $plot?->district?->key !== null;

        return [
            'area_dec' => $cycle?->area_dec ?? $plot?->area_dec,
            'crop_days' => $days !== null && $days >= 0 ? $days : null,
            'district' => $own ? $plot->district->key : $business->district,
            'upazila' => $own ? $plot->upazila?->name_bn : $business->upazila,
        ];
    }

    private static function notOwn(FarmCase $case, string $userId, string $field = 'body'): void
    {
        self::refuse(Membership::query()->withoutGlobalScope('business')->where('business_id', $case->business_id)->where('user_id', $userId)->where('status', Membership::ACTIVE)->exists(), 'own', $field);
    }

    /** @param array<string, string> $values */
    private static function refuse(bool $when, string $reason, string $field = 'body', array $values = []): void
    {
        if ($when) {
            throw new CaseException($reason, $values, $field);
        }
    }

    private static function sent(string $businessId, string $formKey): ?FarmCase
    {
        return FarmCase::everywhere()->where('business_id', $businessId)->where('form_key', $formKey)->first();
    }

    private static function due(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours((int) CaseSettings::get('answer_hours'));
    }

    private static function orNull(string $text): ?string
    {
        return trim($text) === '' ? null : trim($text);
    }

    /** FQ-000001. */
    private static function nextNumber(): string
    {
        $stem = CaseSettings::get('number_prefix').'-';
        DB::select("SELECT pg_advisory_xact_lock(hashtext('farm_cases.number'))");
        $last = DB::table('farm_cases')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) CaseSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
