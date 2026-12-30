<?php

namespace App\Modules\CropPhotos\Support;

use App\Models\Business;
use App\Models\Crop;
use App\Models\User;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Models\CropPhotoFile;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Support\Knowledge;
use App\Modules\Privacy\Support\Consents;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M27.01 A first idea from pictures of a sick plant: the only writer of
 * crop_photos and their files.
 *
 *  - start() keeps the pictures, and shows them to the AI when the farmer
 *    agreed to that; without the AI the pictures still help to compare and
 *    to ask an expert.
 *  - ask() claims the row first, so that two presses ask once and cost once.
 *    The AI may only choose from the checked entries of the crop
 *    (Knowledge::menu); what it answers is read by Guesses.
 *  - answer() keeps what the farmer found when comparing the signs. Doses
 *    are shown only after that, and only out of the entry (view show).
 *  - run() is the nightly job: looks older than the days of the settings go
 *    with their pictures.
 *
 * Added by hand (batch 25).
 */
final class PlantLooks
{
    public const FEATURE = 'crop_photo';

    public const PERMISSION = 'agri.advice.photo.create';

    /** Is the AI there for pictures of plants: switched on, set up for pictures, and not the made-up one on the real site. */
    public static function aiOn(): bool
    {
        return AiSettings::enabled() && AiSettings::featureEnabled(self::FEATURE) && PlantPictures::ready() && AiGateway::takesPictures()
            && (! self::isSample() || app()->environment(['local', 'testing']));
    }

    /** The made-up AI answers; its pages say "নমুনা". */
    public static function isSample(): bool
    {
        return AiSettings::get('provider') === 'fake';
    }

    /** Why the AI cannot be asked now (lang crop_photos.no_ai.<reason>), or null. */
    public static function whyNoAi(Business $business, User $user, ?string $cropId = null): ?string
    {
        return match (true) {
            ! self::aiOn() => 'off',
            ! AiUsage::moduleOn($business) => 'module',
            ! Consents::allowsAi($user) => 'consent',
            $cropId !== null && Knowledge::menu($cropId) === [] => 'no_entries',
            default => null,
        };
    }

    /**
     * @param  array{crop_id: string, operation_id: ?string, plant_part: string, began_days: ?int, words: ?string, form_key: string}  $data
     * @param  list<UploadedFile>  $files
     */
    public static function start(Business $business, User $user, array $data, array $files, bool $askAi): CropPhoto
    {
        $id = (string) $business->getKey();

        if (($old = self::sent($id, $data['form_key'])) !== null) {
            return $old;
        }

        $drawn = PlantPictures::draw($files, (int) CaseSettings::get('look_photos'));
        if ($drawn === null || $drawn === []) {
            throw new CropPhotoException('unreadable');
        }

        $paths = PlantPictures::put($drawn, 'businesses/'.$id.'/crop_photos') ?? throw new CropPhotoException('not_kept');

        try {
            [$look, $new] = DB::transaction(function () use ($id, $user, $data, $drawn, $paths) {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['crop_photos:'.$id]);

                if (($old = self::sent($id, $data['form_key'])) !== null) {
                    return [$old, false];
                }

                $most = (int) CaseSettings::get('photo_per_day');
                if (CropPhoto::everywhere()->where('business_id', $id)->where('created_at', '>=', now('Asia/Dhaka')->startOfDay()->utc())->count() >= $most) {
                    throw new CropPhotoException('per_day', ['count' => Display::number($most)]);
                }

                $look = new CropPhoto;
                $look->forceFill($data + ['business_id' => $id, 'user_id' => $user->getKey()])->save();

                foreach ($paths as $i => $path) {
                    (new CropPhotoFile)->forceFill([
                        'business_id' => $id, 'crop_photo_id' => $look->getKey(), 'page' => $i + 1, 'path' => $path,
                        'size_bytes' => strlen($drawn[$i]['bytes']), 'width' => $drawn[$i]['width'], 'height' => $drawn[$i]['height'], 'created_at' => now(),
                    ])->save();
                }

                return [$look, true];
            });
        } catch (Throwable $e) {
            PlantPictures::remove($paths);
            throw $e;
        }

        if (! $new) {
            PlantPictures::remove($paths);

            return $look;
        }

        return $askAi ? self::ask($look, $business, $user) : $look;
    }

    /** Shows the pictures to the AI; the person has agreed to that just now. Never throws: what goes wrong stands on the row. */
    public static function ask(CropPhoto $look, Business $business, User $user): CropPhoto
    {
        $why = self::whyNoAi($business, $user, (string) $look->crop_id);
        $menu = $why === null ? Knowledge::menu((string) $look->crop_id) : [];

        $claimed = DB::transaction(function () use ($look, $why) {
            $row = self::lock($look);

            if ($row->stateNow() !== CropPhoto::NO_AI || $row->outcome !== null) {
                return null;
            }

            $row->forceFill($why !== null ? ['state' => CropPhoto::NO_AI, 'ai_error' => $why] : [
                'state' => CropPhoto::WAITING, 'ai_error' => null, 'asked_at' => now(),
                'notice_version' => (string) CaseSettings::get('notice_version'), 'notice_at' => now(),
            ])->save();

            return $row;
        });

        if ($claimed === null || $why !== null) {
            return $claimed ?? $look->refresh();
        }

        $answer = ['state' => CropPhoto::NO_AI, 'ai_error' => 'provider_error'];

        try {
            $answer = self::fromAi($claimed, $business, $user, $menu);
        } catch (Throwable $e) {
            report($e);
        }

        return DB::transaction(function () use ($claimed, $answer) {
            $row = self::lock($claimed);

            // Another try began in the meantime: that one counts.
            if ($row->state === CropPhoto::WAITING && $row->asked_at?->equalTo($claimed->asked_at)) {
                $row->forceFill($answer)->save();
            }

            return $row;
        });
    }

    /** What the farmer found: the key of the guess whose signs match, or null for none of them. */
    public static function answer(CropPhoto $look, ?string $key): CropPhoto
    {
        return DB::transaction(function () use ($look, $key) {
            $row = self::lock($look);

            if ($row->state !== CropPhoto::GUESSED) {
                throw new CropPhotoException('nothing_to_compare', field: 'key');
            }

            if ($key !== null && (! in_array($key, array_column($row->toCompare(), 'key'), true) || Knowledge::byKey($key, (string) $row->crop_id) === null)) {
                throw new CropPhotoException('not_a_guess', field: 'key');
            }

            $row->forceFill(['outcome' => $key === null ? 'no_match' : 'matched', 'matched_key' => $key, 'answered_at' => now()])->save();

            return $row;
        });
    }

    /** Compare once more. */
    public static function compareAgain(CropPhoto $look): void
    {
        DB::transaction(fn () => self::lock($look)->forceFill(['outcome' => null, 'matched_key' => null, 'answered_at' => null])->save());
    }

    /** The entries behind these keys that are checked and not outdated now, by key. @param list<string> $keys @return array<string, KnowledgeEntry> */
    public static function entries(CropPhoto $look, array $keys): array
    {
        $entries = [];

        foreach (array_unique($keys) as $key) {
            if (($entry = Knowledge::byKey($key, (string) $look->crop_id)) !== null) {
                $entries[$key] = $entry;
            }
        }

        return $entries;
    }

    public static function delete(CropPhoto $look): void
    {
        DB::transaction(function () use ($look) {
            $row = self::lock($look);
            Audit::record('agri.crop_photo.deleted', $row, summary: __('crop_photos.audit.deleted', ['crop' => (string) $row->crop?->name_bn], 'bn'), business: (string) $row->business_id);
            self::drop($row);
        });
    }

    /** The nightly job. @return int looks that went */
    public static function run(): int
    {
        $gone = 0;

        \App\Support\Privacy\Retention::free(CropPhoto::everywhere(), 'messages', 'business_id', ['user_id'])->where('created_at', '<', \App\Support\Privacy\Retention::before('messages', now()->subDays((int) CaseSettings::get('photo_keep_days'))))
            ->chunkById((int) CaseSettings::get('batch'), function ($looks) use (&$gone) {
                foreach ($looks as $look) {
                    DB::transaction(fn () => self::drop($look));
                    $gone++;
                }
            });

        return $gone;
    }

    /** The account of this person is deleted: the pictures of their closed businesses go, and their name from the others. */
    public static function forget(string $userId): void
    {
        CropPhoto::everywhere()->whereIn('business_id', DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id'))
            ->lazyById(100)->each(fn (CropPhoto $look) => self::drop($look));
        CropPhoto::everywhere()->where('user_id', $userId)->update(['user_id' => null]);
    }

    // -------------------------------------------------------------- inside

    /** @param list<array{key: string, name: string, signs: string}> $menu @return array<string, mixed> columns of the row */
    private static function fromAi(CropPhoto $look, Business $business, User $user, array $menu): array
    {
        $pictures = [];
        $most = (int) AiSettings::get('pictures.max');

        foreach ($look->files()->get()->take($most) as $file) {
            if (($bytes = PlantPictures::bytes((string) $file->path)) === null) {
                return ['state' => CropPhoto::NO_AI, 'ai_error' => 'gone'];
            }
            $pictures[] = ['mime' => 'image/jpeg', 'bytes' => $bytes];
        }

        $crop = Crop::query()->findOrFail($look->crop_id);
        $result = AiGateway::complete($business, $user, self::FEATURE, self::FEATURE, [
            'text' => filled($look->words) ? (string) $look->words : (string) __('crop_photos.log_text', [], 'bn'),
            'crop' => $crop->name_bn.' ('.$crop->name_en.')',
            'part' => (string) __('crop_photos.parts.'.$look->plant_part, [], 'bn'),
            'began' => $look->began_days === null ? null : (string) $look->began_days,
            'menu' => array_map(fn (array $e) => "\n- ".$e['key'].' = '.$e['name'].': '.$e['signs'], $menu),
        ], [
            'json' => true, 'required_keys' => ['result'], 'permission' => self::PERMISSION,
            'client_request_id' => (string) Str::uuid(), 'pictures' => $pictures,
        ]);

        if (! $result->ok) {
            return ['state' => CropPhoto::NO_AI, 'ai_error' => mb_substr((string) $result->error, 0, 40), 'ai_call_id' => $result->callId];
        }

        return Guesses::read($result->json, array_column($menu, 'key')) + ['ai_error' => null, 'ai_call_id' => $result->callId];
    }

    private static function sent(string $businessId, string $formKey): ?CropPhoto
    {
        return CropPhoto::everywhere()->where('business_id', $businessId)->where('form_key', $formKey)->first();
    }

    private static function lock(CropPhoto $look): CropPhoto
    {
        return CropPhoto::everywhere()->lockForUpdate()->findOrFail($look->getKey());
    }

    /** The row with its pictures; the files go when that is settled. */
    private static function drop(CropPhoto $look): void
    {
        $paths = $look->files()->pluck('path')->all();
        $look->delete();
        DB::afterCommit(fn () => PlantPictures::remove($paths));
    }
}
