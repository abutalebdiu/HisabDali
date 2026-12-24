<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\PlatformAdmin;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiReviewItem;
use App\Modules\Home\Support\HomeAi;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M36.08 the reviewer's work on one sampled draft (BR-M36.08-05, -06,
 * FR-M36.08-07, -08). Added by hand.
 *
 *  - view(): only what BR-M36.08-06 allows: masked words and draft states,
 *    kind, field lists, discard reason, input mode, prompt version, latency,
 *    cost and date; the business as "ব্যবসা #f001", the user as a role. No
 *    business or user name, no candidate names, no saved voucher.
 *  - save(): a verdict, the fields in error (needed for model_error,
 *    number_parse_error, name_match_error), a note and a suggested case,
 *    both masked before they are kept. masking_gap clears the draft's text,
 *    answer and card at once and raises the alert (STAND-IN for NTF-37:
 *    audit event + log warning).
 *  - skip(): with a reason (10–250 characters).
 * version guards two reviewers saving the same item.
 */
final class Reviews
{
    public const NEEDS_FIELDS = ['model_error', 'number_parse_error', 'name_match_error'];

    /** Fields a reviewer can name as wrong. */
    public const FIELDS = ['kind', 'voucher_date', 'party', 'lines', 'lines.item', 'lines.category', 'lines.qty', 'lines.unit', 'lines.rate', 'lines.amount',
        'discount', 'payment_state', 'payments', 'payments.account', 'payments.amount', 'operation', 'asset'];

    /** What the reviewer may see of an item. */
    public static function view(AiReviewItem $item): array
    {
        $d = $item->draft;
        // Batch 32: taken for a review before the owner of a home turned AI off: only how it went, none of its words.
        $shut = ! HomeAi::allowed(Business::query()->findOrFail($item->business_id));
        $draft = $shut ? [] : (array) ($d?->draft ?? []);
        $fields = [];
        foreach ((array) ($draft['original']['fields'] ?? $draft['fields'] ?? []) as $path => $f) {
            // States, reasons and the masked words only: never candidate ids or names.
            $fields[$path] = ['state' => $f['state'] ?? null, 'reason' => $f['reason'] ?? null, 'words' => $f['words'] ?? null, 'candidates' => count((array) ($f['candidates'] ?? []))];
        }

        return [
            'business' => $item->businessTag(),
            'role' => $d ? self::role($d) : null,
            'text' => $shut ? null : $d?->input_text_masked,
            'cleared' => $shut || $d === null || $d->text_cleared_at !== null,
            'kind' => $d?->draft_kind,
            'status' => $d?->status,
            'error_code' => $d?->error_code,
            'unsupported_kind' => $d?->unsupported_kind,
            'input_mode' => $d?->input_mode,
            'prompt_version' => $d?->prompt_version,
            'latency_ms' => $d?->latency_ms,
            'cost_paisa' => (int) ($d?->cost_paisa ?? 0),
            'created_at' => $d?->created_at,
            'discard_reason' => $d?->discard_reason,
            'draft_fields' => (array) ($d?->draft_fields ?? []),
            'edited_fields' => (array) ($d?->edited_fields ?? []),
            'resolved_fields' => (array) ($d?->resolved_fields ?? []),
            'fields' => $fields,
            'unhandled' => (array) ($draft['unhandled'] ?? []),
            'ai_json' => $shut ? null : $d?->ai_json,
        ];
    }

    public static function save(AiReviewItem $item, PlatformAdmin $admin, array $data, int $version): AiReviewItem
    {
        return DB::transaction(function () use ($item, $admin, $data, $version) {
            $row = AiReviewItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if ($row->version !== $version) {
                throw new DraftException('review_changed');
            }
            if ($row->status === AiReviewItem::EXPIRED) {
                throw new DraftException('review_expired');
            }

            $verdict = (string) $data['verdict'];
            $errorFields = array_values(array_intersect(self::FIELDS, (array) ($data['error_fields'] ?? [])));
            if (in_array($verdict, self::NEEDS_FIELDS, true) && $errorFields === []) {
                throw new DraftException('fields_needed', ['error_fields' => 'fields_needed']);
            }

            $draft = AiDraft::everywhere()->find($row->ai_draft_id);
            $masker = new DraftMasker(Business::query()->findOrFail($row->business_id));
            $old = ['verdict' => $row->verdict, 'status' => $row->status];

            $row->forceFill([
                'status' => AiReviewItem::REVIEWED,
                'verdict' => $verdict,
                'error_fields' => in_array($verdict, self::NEEDS_FIELDS, true) ? $errorFields : [],
                'note' => $masker->text(self::cut($data['note'] ?? null, (int) AiDraftSettings::get('review.note_max'))),
                'eval_suggestion' => $masker->text(self::cut($data['eval_suggestion'] ?? null, (int) AiDraftSettings::get('review.eval_max'))),
                'reviewed_by' => $admin->getKey(),
                'reviewed_at' => now(),
                'version' => $row->version + 1,
            ])->save();

            if ($verdict === 'masking_gap' && $draft !== null) {
                self::clearText($draft);
                Audit::record('ai.assistant.review.masking_gap', $row, summary: __('ai_review.messages.masking_gap_alert', ['id' => substr((string) $draft->id, 0, 8)], 'bn'),
                    meta: ['ai_draft_id' => (string) $draft->id], business: false, actorType: 'admin');
                Log::warning('ai.assistant masking gap reported', ['ai_draft_id' => (string) $draft->id]);
            }

            Audit::record('ai.assistant.review.saved', $row, summary: __('ai_review.verdicts.'.$verdict, [], 'bn'),
                changes: ['verdict' => [$old['verdict'], $verdict], 'status' => [$old['status'], AiReviewItem::REVIEWED]],
                meta: ['error_fields' => $row->error_fields], business: false, actorType: 'admin');

            return $row;
        });
    }

    public static function skip(AiReviewItem $item, string $reason, int $version): AiReviewItem
    {
        return DB::transaction(function () use ($item, $reason, $version) {
            $row = AiReviewItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if ($row->version !== $version) {
                throw new DraftException('review_changed');
            }
            if ($row->status !== AiReviewItem::PENDING) {
                throw new DraftException('review_not_pending');
            }

            $masker = new DraftMasker(Business::query()->findOrFail($row->business_id));
            $row->forceFill([
                'status' => AiReviewItem::SKIPPED,
                'note' => $masker->text(self::cut($reason, (int) AiDraftSettings::range('review.skip_reason')[1])),
                'version' => $row->version + 1,
            ])->save();

            Audit::record('ai.assistant.review.skipped', $row, summary: __('ai_review.statuses.skipped', [], 'bn'), business: false, actorType: 'admin');

            return $row;
        });
    }

    /** FR-M36.08-08 and the 90-day clean-up: the masked words, the answer and the card go; the counts stay. */
    public static function clearText(AiDraft $draft): void
    {
        $draft->forceFill([
            'input_text_masked' => null,
            'ai_json' => null,
            'draft' => null,
            'final_values' => $draft->final_values !== null ? array_merge((array) $draft->final_values, ['notes' => null]) : null,
            'text_cleared_at' => now(),
        ])->save();
    }

    /** মালিক, ম্যানেজার, ডাটা এন্ট্রি … — the user's role in the business, never the name. */
    private static function role(AiDraft $d): ?string
    {
        $m = Membership::query()->withoutGlobalScope('business')->where('business_id', $d->business_id)
            ->where('user_id', $d->user_id)->with(['role' => fn ($q) => $q->withoutGlobalScope('business')])->first();

        if ($m === null || $m->role === null) {
            return null;
        }

        return (string) (app()->getLocale() === 'en' ? $m->role->name_en : $m->role->name_bn);
    }

    private static function cut(?string $text, int $max): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, max(1, $max));
    }
}
