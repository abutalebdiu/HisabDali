<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiDraftPhoto;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M36.03 Entry draft from a photo of a receipt, memo or challan. Added by
 * hand (batch 11).
 *
 *   start()  checks (module, kinds, consent, notice, photos on), looks for
 *            the same photo, asks the gateway (feature and prompt
 *            "photo_draft") and keeps the draft with its photos;
 *   again()  the same photos read once more, as another kind of paper: a new
 *            draft takes the place of the old one (one more AI request).
 *
 * From there it is an ordinary draft: the same card, the same confirm
 * through EntryDrafts, nothing is posted before the person says so. A
 * picture goes out as it is (it cannot be masked), so the person agrees to
 * that at every upload and an administrator opens real sending on the
 * server (HISAB_AI_PICTURES).
 */
final class PhotoDrafts
{
    public const FEATURE = 'photo_draft';

    public const PROMPT = 'photo_draft';

    /** Can a photo be taken at all now (switch, provider, GD)? */
    public static function on(): bool
    {
        return AiSettings::enabled() && AiSettings::featureEnabled(self::FEATURE) && DraftPhotos::ready() && AiGateway::takesPictures();
    }

    /** Kinds of entry this paper may become for this person. @return list<string> */
    public static function kinds(Business $b, string $paper): array
    {
        return array_values(array_intersect(AiDraftSettings::list('photo.papers.'.$paper), DraftKinds::allowed($b)));
    }

    /** Papers with at least one kind the person may enter. @return list<string> */
    public static function papers(Business $b): array
    {
        return array_values(array_filter(PhotoReading::PAPERS, fn (string $p) => self::kinds($b, $p) !== []));
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return array{draft: ?AiDraft, error: ?string, message: ?string, same: ?AiDraft}
     */
    public static function start(Business $b, User $u, array $files, string $paper, ?string $clientRequestId = null, bool $sameIsFine = false): array
    {
        if (($error = self::refusal($b, $u, $paper)) !== null) {
            return self::failed($error);
        }

        // The same request twice (a double press) gives the same draft.
        $crid = $clientRequestId !== null && Str::isUuid($clientRequestId) ? strtolower($clientRequestId) : null;
        if ($crid !== null && ($old = AiDraft::everywhere()->where('user_id', $u->getKey())->where('client_request_id', $crid)->first()) !== null) {
            return ['draft' => $old, 'error' => null, 'message' => null, 'same' => null];
        }

        $pictures = [];
        foreach (array_slice(array_values($files), 0, (int) AiDraftSettings::get('photo.max_pages')) as $file) {
            if (($p = DraftPhotos::prepare((string) $file->getRealPath())) === null) {
                return self::failed('photo_unreadable');
            }
            $pictures[] = $p;
        }

        if (! $sameIsFine && ($same = self::same($b, array_column($pictures, 'sha256'))) !== null) {
            return self::failed('photo_same', $same);
        }

        return self::read($b, $u, $pictures, $paper, $crid, null);
    }

    /** @return array{draft: ?AiDraft, error: ?string, message: ?string, same: ?AiDraft} */
    public static function again(AiDraft $draft, User $u, string $paper): array
    {
        $b = Business::query()->findOrFail($draft->business_id);

        if (! $draft->isPhoto() || $draft->isSaved()) {
            return self::failed('already_recorded');
        }
        if (($error = self::refusal($b, $u, $paper)) !== null) {
            return self::failed($error);
        }
        if (($pictures = DraftPhotos::pictures($draft)) === []) {
            return self::failed('photo_gone');
        }

        return self::read($b, $u, $pictures, $paper, null, (string) $draft->getKey());
    }

    /** A draft still open, or an entry still in the books, made from one of these photos. */
    public static function same(Business $b, array $hashes): ?AiDraft
    {
        $ids = AiDraftPhoto::everywhere()->where('business_id', $b->getKey())->whereIn('sha256', $hashes)->pluck('ai_draft_id')->all();

        return $ids === [] ? null : AiDraft::everywhere()->where('business_id', $b->getKey())->whereIn('id', $ids)
            ->where(fn ($q) => $q->where('status', AiDraft::DRAFTED)
                ->orWhere(fn ($s) => $s->whereIn('status', [AiDraft::CONFIRMED, AiDraft::CHANGED])
                    ->whereHas('voucher', fn ($v) => $v->where('status', Voucher::POSTED))))
            ->latest('created_at')->first();
    }

    /** Lines and total on the paper that do not agree: the paper's total in paisa, or null when they do (or it has none). */
    public static function totalOff(AiDraft $d, array $draft, array $eval): ?int
    {
        $paper = $d->isPhoto() ? DraftForm::paisa($draft['spoken_total'] ?? null) : null;

        return $paper !== null && $paper !== (int) $eval['total'] ? $paper : null;
    }

    // ------------------------------------------------------------------

    /** @param  list<array{bytes: string, mime: string, width: int, height: int, sha256: string}>  $pictures */
    private static function read(Business $b, User $u, array $pictures, string $paper, ?string $crid, ?string $parentId): array
    {
        $kinds = self::kinds($b, $paper);
        $started = hrtime(true);
        $r = AiGateway::complete($b, $u, self::FEATURE, self::PROMPT, [
            // What the log shows in place of the user's words: the picture itself is never logged.
            'text' => __('ai_photos.log_text', ['n' => (string) count($pictures)], 'bn'),
            'paper' => $paper,
            'business_name' => (string) $b->name,
            'allowed_kinds' => $kinds,
            'today' => EntryDrafts::today($b)->toDateString(),
        ], [
            'json' => true,
            'permission' => AiDraftKeys::ENTRY_CREATE,
            'client_request_id' => $crid,
            'pictures' => array_map(fn ($p) => ['mime' => $p['mime'], 'bytes' => $p['bytes']], $pictures),
            'timeout' => (int) AiDraftSettings::get('photo.timeout_seconds'),
        ]);
        $latency = (int) round((hrtime(true) - $started) / 1e6);

        if (! $r->ok && ($r->callId === null || $r->limited)) {
            return ['draft' => null, 'error' => (string) $r->error, 'message' => $r->message ?? AiGateway::message((string) $r->error), 'same' => null];
        }

        $draft = DB::transaction(function () use ($b, $u, $r, $crid, $parentId, $latency, $kinds, $paper, $pictures) {
            $draft = EntryDrafts::fromAi($b, $u, '', $r->json, $r->ok, $r->error, [
                'ai_call_id' => $r->callId,
                'client_request_id' => $crid,
                'parent_id' => $parentId,
                'latency_ms' => $latency,
                'input_tokens' => $r->inputTokens,
                'output_tokens' => $r->outputTokens,
                'cost_paisa' => $r->costPaisa,
                'prompt_version' => $r->promptVersion,
                'allowed_kinds' => $kinds,
                'paper' => $paper,
            ]);
            DraftPhotos::put($draft, $pictures);

            return $draft;
        });

        return ['draft' => $draft, 'error' => null, 'message' => null, 'same' => null];
    }

    /** Why no photo can be read now, or null. */
    private static function refusal(Business $b, User $u, string $paper): ?string
    {
        return match (true) {
            ! DraftKinds::moduleOn($b) => 'module_off',
            ! self::on() => 'photo_off',
            ! \App\Modules\Home\Support\HomeAi::allowed($b) => 'home_off', // batch 32
            ! Consents::allowsAi($u) => 'consent_required',
            self::kinds($b, $paper) === [] => 'no_kinds',
            default => null,
        };
    }

    private static function failed(string $error, ?AiDraft $same = null): array
    {
        $key = str_starts_with($error, 'photo_') ? 'ai_photos.messages.'.$error : 'ai_drafts.messages.'.$error;

        return ['draft' => null, 'error' => $error, 'message' => __($key), 'same' => $same];
    }
}
