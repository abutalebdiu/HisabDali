<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Privacy\Support\Consents;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M36.02 Entry draft from Bangla words, confirmed by the user. Added by hand.
 *
 *   start()   checks (module, kinds, consent, length), asks the AI gateway
 *             (THE AI CONTRACT: AiGateway::complete(…, 'entry_draft',
 *             'entry_draft', …, ['json' => true])), keeps the masked words
 *             and the draft; nothing is posted (FR-M36.02-19).
 *   fromAi()  the draft from an answer (also the seam the tests use).
 *   refresh() the user's changes on the card, worked out again — no new AI call.
 *   confirm() only on the user's press: the EXISTING service saves the
 *             entry (SalesService, PurchaseBook, CategoryVouchers) with
 *             origin "ai"; the draft records what changed (BR-M36.08-02).
 *   discard() the user's "বাতিল" (with an optional reason) or a system close.
 *   closeStale() the hourly job: open drafts past ai_drafts.draft_ttl_hours,
 *             of a business whose AI module is off, of a user whose consent
 *             was withdrawn.
 *
 * M36.03 (batch 11): PhotoDrafts asks the gateway about a photo and hands the
 * answer to fromAi() with meta "paper"; everything after that is the same,
 * plus two things the person must look at before saving: a total on the
 * paper that the lines do not give, and a bill like it already in the books.
 *
 * Status changes only drafted → confirmed | changed | discarded; a closed
 * draft is never opened again (already_recorded).
 */
final class EntryDrafts
{
    public const FEATURE = 'entry_draft';

    public const PROMPT = 'entry_draft';

    /**
     * @return array{draft: ?AiDraft, error: ?string, message: ?string, limited: bool}
     */
    public static function start(Business $b, User $u, string $text, ?string $kindHint = null, ?string $clientRequestId = null, ?string $parentId = null, bool $spoken = false): array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', (string) BanglaInput::text($text)));
        $fail = fn (string $code, array $params = [], bool $limited = false) => ['draft' => null, 'error' => $code, 'message' => __('ai_drafts.messages.'.$code, $params), 'limited' => $limited];

        if (! DraftKinds::moduleOn($b)) {
            return $fail('module_off');
        }
        if (! \App\Modules\Home\Support\HomeAi::allowed($b)) {
            return $fail('home_off'); // batch 32
        }
        if (! Consents::allowsAi($u)) {
            return $fail('consent_required');
        }
        $kinds = DraftKinds::allowed($b);
        if ($kinds === []) {
            return $fail('no_kinds');
        }
        if ($text === '') {
            return $fail('input_empty');
        }
        $max = (int) AiDraftSettings::get('max_input_chars');
        if (mb_strlen($text) > $max) {
            return $fail('input_too_long', ['max' => $max]);
        }
        if ($kindHint !== null && ! in_array($kindHint, $kinds, true)) {
            $kindHint = null;
        }

        // FR-M36.02-22: the same request twice gives the same draft, with no new call.
        $crid = $clientRequestId !== null && Str::isUuid($clientRequestId) ? strtolower($clientRequestId) : null;
        if ($crid !== null && ($old = AiDraft::everywhere()->where('user_id', $u->getKey())->where('client_request_id', $crid)->first()) !== null) {
            return ['draft' => $old, 'error' => null, 'message' => null, 'limited' => false];
        }

        $started = hrtime(true);
        $r = AiGateway::complete($b, $u, self::FEATURE, self::PROMPT, [
            'text' => $text,
            'allowed_kinds' => $kinds,
            'kind_hint' => $kindHint ?? '',
            'today' => self::today($b)->toDateString(),
        ], [
            'json' => true,
            'permission' => AiDraftKeys::ENTRY_CREATE,
            'client_request_id' => $crid,
            'timeout' => (int) AiDraftSettings::get('timeout_seconds'),
        ]);
        $latency = (int) round((hrtime(true) - $started) / 1e6);

        if (! $r->ok && ($r->callId === null || $r->limited)) {
            // Refused before a call (switch, limit, consent, size): no draft row (FR-M36.01-17).
            return ['draft' => null, 'error' => (string) $r->error, 'message' => $r->message ?? AiGateway::message((string) $r->error), 'limited' => $r->limited];
        }

        $draft = self::fromAi($b, $u, $text, $r->json, $r->ok, $r->error, [
            'ai_call_id' => $r->callId,
            'client_request_id' => $crid,
            'kind_hint' => $kindHint,
            'parent_id' => $parentId,
            'latency_ms' => $latency,
            'input_tokens' => $r->inputTokens,
            'output_tokens' => $r->outputTokens,
            'cost_paisa' => $r->costPaisa,
            'prompt_version' => $r->promptVersion ?? null,
            'allowed_kinds' => $kinds,
            'spoken' => $spoken,
        ]);

        return ['draft' => $draft, 'error' => null, 'message' => null, 'limited' => false];
    }

    /**
     * The draft row from the model's answer. $text is the user's normalised
     * words (read here, never stored); only the masked text is kept.
     */
    public static function fromAi(Business $b, User $u, string $text, ?array $json, bool $ok, ?string $error, array $meta = []): AiDraft
    {
        $masker = new DraftMasker($b, $u);
        $paper = $meta['paper'] ?? null;
        $ai = $paper === null ? AiJson::normalize($json) : PhotoReading::normalize($json);
        // A photo: the words are the lines that stand on the paper.
        $text = $paper === null ? (string) BanglaInput::text($text) : PhotoReading::text($ai);
        $kept = $paper === null ? $text : implode("\n", $ai['paper_text']);
        $allowed = (array) ($meta['allowed_kinds'] ?? AiDraftSettings::list('draft_types'));

        $row = [
            'business_id' => $b->getKey(),
            'user_id' => $u->getKey(),
            'ai_call_id' => $meta['ai_call_id'] ?? null,
            'client_request_id' => $meta['client_request_id'] ?? null,
            'parent_id' => $meta['parent_id'] ?? null,
            'kind_hint' => $meta['kind_hint'] ?? null,
            'input_mode' => match (true) {
                $paper !== null => 'photo',
                (bool) ($meta['spoken'] ?? false) => 'voice',
                default => 'text',
            },
            'paper_kind' => $paper,
            'notice_version' => $paper === null ? null : (string) AiDraftSettings::get('photo.notice_version'),
            'notice_at' => $paper === null ? null : now(),
            'input_text_masked' => $kept === '' ? null : $masker->text($kept),
            'ai_json' => $json !== null ? $masker->array($json) : null,
            'prompt_version' => $meta['prompt_version'] ?? null,
            'latency_ms' => $meta['latency_ms'] ?? null,
            'input_tokens' => (int) ($meta['input_tokens'] ?? 0),
            'output_tokens' => (int) ($meta['output_tokens'] ?? 0),
            'cost_paisa' => (int) ($meta['cost_paisa'] ?? 0),
        ];

        $failed = match (true) {
            ! $ok => $error ?: 'provider_error',
            $ai['result'] === 'unsupported' => 'unsupported',
            $ai['result'] === 'not_understood' || $ai['draft_kind'] === null => 'not_understood',
            ! in_array($ai['draft_kind'], $allowed, true) => 'kind_not_allowed',
            default => null,
        };

        $draft = new AiDraft;
        $draft->forceFill($row);

        if ($failed !== null) {
            $draft->forceFill([
                'status' => AiDraft::FAILED,
                'error_code' => $failed,
                'draft_kind' => $failed === 'kind_not_allowed' ? null : $ai['draft_kind'],
                'unsupported_kind' => $ai['unsupported_kind'] ?? ($failed === 'kind_not_allowed' ? 'other' : null),
            ])->save();
        } else {
            $resolver = new DraftResolver(new DraftRecords($b), self::today($b), $paper);
            $built = $resolver->build($ai['draft_kind'], $ai, $text);
            $built = $paper === null ? $built : PhotoReading::mark($built, $ai['unsure']);
            $built['fields'] = self::maskWords($built['fields'], $masker);
            $built['unhandled'] = array_values(array_filter(array_map(fn ($w) => $masker->text((string) $w), $built['unhandled'])));
            $built['original'] = ['values' => $built['values'], 'fields' => $built['fields']];

            $draft->forceFill([
                'status' => AiDraft::DRAFTED,
                'draft_kind' => $ai['draft_kind'],
                'draft' => $built,
                'draft_fields' => DraftDiff::draftFields($built['fields']),
            ])->save();
        }

        if (! empty($meta['parent_id'])) {
            self::supersede((string) $meta['parent_id'], $u, (string) $draft->id);
        }

        return $draft;
    }

    /** What the card shows: values, field states and the worked-out totals. */
    public static function card(AiDraft $d): array
    {
        $b = self::business($d);
        $draft = (array) $d->draft;
        $values = (array) ($draft['values'] ?? []);
        $eval = DraftForm::evaluate(new DraftRecords($b), (string) $d->draft_kind, DraftForm::clean($values, (string) $d->draft_kind), self::today($b), self::maxLines($d));

        return [
            'values' => $values, 'fields' => (array) ($draft['fields'] ?? []), 'eval' => $eval, 'draft' => $draft,
            'totalOff' => PhotoDrafts::totalOff($d, $draft, $eval),
            'similar' => $d->isPhoto() ? SimilarBills::find($b, (string) $d->draft_kind, $eval) : [],
        ];
    }

    /** FR-M36.02-16: the user's changes, worked out again; no AI call, nothing counted. */
    public static function refresh(AiDraft $d, array $posted, User $u): AiDraft
    {
        self::assertOpen($d, $u);
        $draft = (array) $d->draft;
        $values = DraftForm::clean($posted, (string) $d->draft_kind);
        $draft['fields'] = self::userSet((array) ($draft['values'] ?? []), $values, (array) ($draft['fields'] ?? []));
        $draft['values'] = $values;
        $d->forceFill(['draft' => $draft])->save();

        return $d;
    }

    /**
     * FR-M36.02-19, -20: save the entry through the existing service, only on
     * the user's press. $checksSeen: the user ticked "I looked at the amber fields".
     */
    public static function confirm(AiDraft $draft, array $posted, User $u, bool $checksSeen): Voucher
    {
        return DB::transaction(function () use ($draft, $posted, $u, $checksSeen) {
            $d = AiDraft::everywhere()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail();
            self::assertOpen($d, $u);
            $b = self::business($d);
            $kind = (string) $d->draft_kind;

            if (! DraftKinds::moduleOn($b)) {
                throw new DraftException('module_off');
            }
            // Batch 32: like a consent taken back, a switch turned off again stops what AI read before.
            if (! \App\Modules\Home\Support\HomeAi::allowed($b)) {
                throw new DraftException('home_off');
            }
            if (! Consents::allowsAi($u)) {
                throw new DraftException('consent_required');
            }
            if (! DraftKinds::userMay($kind)) {
                throw new DraftException('forbidden');
            }

            $records = new DraftRecords($b);
            $values = DraftForm::clean($posted, $kind);
            $eval = DraftForm::evaluate($records, $kind, $values, self::today($b), self::maxLines($d));

            if ($eval['errors'] !== []) {
                throw new DraftException('fix_fields', $eval['errors']);
            }

            $draftData = (array) $d->draft;
            $fields = self::userSet((array) ($draftData['values'] ?? []), $values, (array) ($draftData['fields'] ?? []));
            $amber = array_filter($fields, fn ($f) => in_array($f['state'] ?? 'ok', DraftResolver::AMBER, true));
            $look = $amber !== [] || $eval['large'] || PhotoDrafts::totalOff($d, $draftData, $eval) !== null
                || ($d->isPhoto() && SimilarBills::find($b, $kind, $eval) !== []);
            if ($look && ! $checksSeen) {
                throw new DraftException('checks_needed', array_map(fn () => 'check_needed', $amber));
            }

            $voucher = self::post($b, $kind, DraftForm::serviceInput($records, $kind, $eval), (string) $u->getKey());

            $original = (array) ($draftData['original'] ?? ['values' => $draftData['values'] ?? [], 'fields' => $draftData['fields'] ?? []]);
            $diff = DraftDiff::compare($original, $values);
            $status = $diff['edited'] === [] ? AiDraft::CONFIRMED : AiDraft::CHANGED;
            $masker = new DraftMasker($b, $u);

            $final = $values;
            $final['notes'] = $masker->text($final['notes']);
            $final['new_party_name'] = $final['new_party_name'] !== null ? '[NEW_PARTY]' : null;
            $draftData['values'] = $final;
            $draftData['fields'] = $fields;

            $d->forceFill([
                'status' => $status,
                'final_values' => $final,
                'draft' => self::scrub($draftData),
                'edited_fields' => $diff['edited'],
                'resolved_fields' => $diff['resolved'],
                'diffs' => array_map(fn ($x) => $x['field'] === 'party' && is_string($x['to']) && str_starts_with($x['to'], 'new:') ? ['field' => 'party', 'from' => $x['from'], 'to' => '[NEW_PARTY]'] : $x, $diff['diffs']),
                'voucher_id' => $voucher->getKey(),
                'total_paisa' => (int) $voucher->total_paisa,
                'confirmed_at' => now(),
            ])->save();

            if ($d->isPhoto()) {
                DraftPhotos::keepWith($d, $voucher);
            }

            Audit::record('ai.assistant.draft.confirmed', $d,
                summary: __('ai_drafts.audit.confirmed', ['kind' => __('ai_drafts.kinds.'.$kind), 'no' => (string) $voucher->number], 'bn'),
                meta: ['draft_kind' => $kind, 'voucher_id' => (string) $voucher->getKey(), 'status' => $status, 'edited_fields' => $diff['edited']],
                business: $b, actor: $u);

            return $voucher;
        });
    }

    /** The user's "বাতিল" (reason optional, BR-M36.08-02) or a system close (superseded, timeout, consent_withdrawn, module_off). */
    public static function discard(AiDraft $draft, ?string $reason, ?User $u, bool $system = false): AiDraft
    {
        return DB::transaction(function () use ($draft, $reason, $u, $system) {
            $d = AiDraft::everywhere()->whereKey($draft->getKey())->lockForUpdate()->firstOrFail();

            if ($system) {
                if (! $d->isOpen()) {
                    return $d;
                }
                $reason = in_array($reason, AiDraftSettings::list('system_reasons'), true) ? $reason : 'timeout';
            } else {
                self::assertOpen($d, $u);
                $reason = in_array($reason, AiDraftSettings::list('user_reasons'), true) ? $reason : null;
            }

            $d->forceFill([
                'status' => AiDraft::DISCARDED,
                'discard_reason' => $reason,
                'discarded_at' => now(),
                'draft' => self::scrub((array) $d->draft),
            ])->save();

            Audit::record('ai.assistant.draft.discarded', $d, summary: __('ai_drafts.audit.discarded', ['reason' => $reason ? __('ai_drafts.reasons.'.$reason, [], 'bn') : '—'], 'bn'),
                meta: ['draft_kind' => $d->draft_kind, 'reason' => $reason], business: (string) $d->business_id,
                actor: $system ? null : $u, actorType: $system ? 'system' : null);

            return $d;
        });
    }

    /**
     * Hourly job: close open drafts that can no longer be confirmed.
     *
     * @return array{timeout: int, module_off: int, consent_withdrawn: int}
     */
    public static function closeStale(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $counts = ['timeout' => 0, 'module_off' => 0, 'consent_withdrawn' => 0];
        $cut = $now->subHours((int) AiDraftSettings::get('draft_ttl_hours'));

        AiDraft::everywhere()->where('status', AiDraft::DRAFTED)->where('created_at', '<', $cut)
            ->orderBy('created_at')->limit(5000)->get()
            ->each(function (AiDraft $d) use (&$counts) {
                self::discard($d, 'timeout', null, true);
                $counts['timeout']++;
            });

        $open = AiDraft::everywhere()->where('status', AiDraft::DRAFTED)->with(['businessRow', 'user'])->limit(5000)->get();
        foreach ($open as $d) {
            try {
                if ($d->businessRow !== null && ! DraftKinds::moduleOn($d->businessRow)) {
                    self::discard($d, 'module_off', null, true);
                    $counts['module_off']++;
                } elseif ($d->user !== null && ! Consents::allowsAi($d->user)) {
                    self::discard($d, 'consent_withdrawn', null, true);
                    $counts['consent_withdrawn']++;
                }
            } catch (Throwable) {
                // One bad row does not stop the rest.
            }
        }

        return $counts;
    }

    /** The user's own drafts of the last ai_drafts.history_days (FR-M36.02-24). */
    public static function history(User $u, ?string $search = null)
    {
        return AiDraft::query()->where('user_id', $u->getKey())
            ->where('created_at', '>=', now()->subDays((int) AiDraftSettings::get('history_days')))
            ->search($search)
            ->orderByDesc('created_at');
    }

    public static function today(Business $b): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }

    /** Item lines a paper may have; null = the usual number (ai_drafts.max_lines). */
    public static function maxLines(AiDraft $d): ?int
    {
        return $d->isPhoto() ? ((int) AiDraftSettings::get('photo.max_lines.'.$d->draft_kind) ?: null) : null;
    }

    // ---------------------------------------------------------------- internals

    private static function post(Business $b, string $kind, array $input, string $userId): Voucher
    {
        try {
            switch ($kind) {
                case 'sale':
                    return SalesService::createSale($b, $input, $userId, 'ai')[0];
                case 'collection':
                    return SalesService::createCollection($b, $input, $userId, 'ai');
                case 'expense':
                case 'income':
                    return CategoryVouchers::record($b, $kind, $input, $userId, 'ai');
                case 'purchase':
                    // STAND-IN: PurchaseBook::purchase has no $origin; the voucher is marked "ai" in the same transaction (batch report).
                    return self::markAi(PurchaseBook::purchase($b, $input, $userId, ['ai_draft' => true]));
                case 'supplier_payment':
                    return self::markAi(PurchaseBook::payment($b, $input, $userId));
            }
        } catch (DraftException $e) {
            throw $e;
        } catch (SalesException $e) {
            throw new DraftException('service', [], $e->userMessage());
        } catch (Throwable $e) {
            $message = Vouchers::message($e);
            if ($message === null) {
                throw $e;
            }
            throw new DraftException('service', [], $message);
        }

        throw new DraftException('forbidden');
    }

    private static function markAi(Voucher $voucher): Voucher
    {
        Voucher::query()->withoutGlobalScopes()->whereKey($voucher->getKey())->update(['origin' => 'ai']);
        $voucher->origin = 'ai';

        return $voucher;
    }

    private static function assertOpen(AiDraft $d, ?User $u): void
    {
        if ($u !== null && (string) $d->user_id !== (string) $u->getKey()) {
            throw new DraftException('not_yours');
        }
        if ($d->isSaved()) {
            throw new DraftException('already_saved');
        }
        if ($d->status !== AiDraft::DRAFTED) {
            throw new DraftException($d->discard_reason === 'timeout' ? 'timed_out' : 'already_recorded');
        }
        if ($d->created_at !== null && $d->created_at->lt(now()->subHours((int) AiDraftSettings::get('draft_ttl_hours')))) {
            throw new DraftException('timed_out');
        }
    }

    private static function supersede(string $parentId, User $u, string $childId): void
    {
        $parent = AiDraft::everywhere()->whereKey($parentId)->where('user_id', $u->getKey())->first();

        if ($parent !== null && $parent->isOpen() && (string) $parent->id !== $childId) {
            self::discard($parent, 'superseded', null, true);
        }
    }

    /** A field the user changed on the card is the user's own value now (state ok). */
    private static function userSet(array $before, array $after, array $fields): array
    {
        $a = DraftDiff::flatten($before);
        $b = DraftDiff::flatten($after);

        foreach ($b as $path => $value) {
            if (($a[$path] ?? null) !== $value) {
                $fields[$path] = ['state' => 'ok', 'reason' => 'user'];
            }
        }
        foreach (array_keys($fields) as $path) {
            if (preg_match('/^(lines|payments)\.\d+\./', $path) && ! array_key_exists($path, $b) && ! str_ends_with($path, '.unit')) {
                unset($fields[$path]);
            }
        }

        return $fields;
    }

    private static function maskWords(array $fields, DraftMasker $masker): array
    {
        foreach ($fields as $path => $f) {
            if (isset($f['words'])) {
                $fields[$path]['words'] = $masker->text((string) $f['words']);
            }
        }

        return $fields;
    }

    /** A closed draft keeps no new-party name or free note in its card. */
    private static function scrub(array $draft): array
    {
        foreach (['values', 'original'] as $key) {
            $values = $key === 'original' ? ($draft['original']['values'] ?? null) : ($draft['values'] ?? null);
            if (! is_array($values)) {
                continue;
            }
            if (($values['new_party_name'] ?? null) !== null) {
                $values['new_party_name'] = '[NEW_PARTY]';
            }
            if ($key === 'original') {
                $draft['original']['values'] = $values;
            } else {
                $draft['values'] = $values;
            }
        }
        if (isset($draft['fields']['party']['words']) && ($draft['fields']['party']['state'] ?? null) === 'new') {
            $draft['fields']['party']['words'] = '[NEW_PARTY]';
        }

        return $draft;
    }

    private static function business(AiDraft $d): Business
    {
        return $d->relationLoaded('businessRow') && $d->businessRow ? $d->businessRow : Business::query()->findOrFail($d->business_id);
    }
}
