<?php

namespace App\Modules\Sellers\Support;

use App\Models\ProductCategory;
use App\Modules\Sellers\Models\ModerationRule;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M24.05 Saves, deletes and opens the platform's product rules, each with
 * an audit row (old and new values). Added by hand (batch 10).
 */
final class ModerationRules
{
    /** Every active category, a sub-category under its parent's name. @return array<string, string> */
    public static function categoryOptions(): array
    {
        return ProductCategory::query()->active()->with('parent')->get()
            ->mapWithKeys(fn (ProductCategory $c) => [(string) $c->getKey() => ($c->parent ? $c->parent->label().' › ' : '').$c->label()])
            ->all();
    }

    /** @param  array<string, mixed>  $data  validated form fields */
    public static function save(?ModerationRule $rule, array $data): ModerationRule
    {
        return DB::transaction(function () use ($rule, $data) {
            $new = $rule === null;
            $rule ??= new ModerationRule;

            // A field the chosen kind of rule does not use is emptied, so old values never linger.
            $data['category_id'] = $data['match_type'] === ModerationRule::CATEGORY ? $data['category_id'] : null;
            $data['terms'] = $data['match_type'] === ModerationRule::CATEGORY ? null : $data['terms'];
            $data['licence_type'] = $data['action'] === ModerationRule::LICENCE ? $data['licence_type'] : null;

            // Permission was given for one thing: a changed target or licence closes it again.
            $target = ! $new && ($rule->match_type !== $data['match_type'] || (string) $rule->category_id !== (string) $data['category_id']
                || (string) $rule->terms !== (string) $data['terms'] || $rule->action !== $data['action'] || (string) $rule->licence_type !== (string) $data['licence_type']);

            $rule->fill($data);
            if ($target) {
                $rule->forceFill(['legal_open' => false, 'legal_note' => null, 'legal_changed_at' => null, 'legal_changed_by' => null]);
            }
            $rule->save();

            Audit::record('admin.moderation.rule_'.($new ? 'created' : 'updated'), $rule,
                summary: __('moderation_rules.audit.saved', ['title' => $rule->title_bn], 'bn'),
                changes: $new ? [] : Audit::diff($rule), business: false);

            return $rule;
        });
    }

    public static function delete(ModerationRule $rule): void
    {
        DB::transaction(function () use ($rule) {
            Audit::record('admin.moderation.rule_deleted', $rule,
                summary: __('moderation_rules.audit.deleted', ['title' => $rule->title_bn], 'bn'),
                meta: ['match_type' => $rule->match_type, 'terms' => $rule->terms, 'action' => $rule->action], business: false);
            $rule->delete();
        });
    }

    /** The legal permission of a "needs a licence" rule came (open) or was taken back. */
    public static function setLegal(ModerationRule $rule, bool $open, string $note, string $adminId): bool
    {
        return DB::transaction(function () use ($rule, $open, $note, $adminId) {
            $row = ModerationRule::query()->lockForUpdate()->findOrFail($rule->getKey());

            if ($row->action !== ModerationRule::LICENCE || $row->legal_open === $open) {
                return false;
            }

            $row->forceFill(['legal_open' => $open, 'legal_note' => $note, 'legal_changed_at' => now(), 'legal_changed_by' => $adminId])->save();

            Audit::record('admin.moderation.legal_'.($open ? 'opened' : 'closed'), $row,
                summary: __('moderation_rules.audit.'.($open ? 'opened' : 'closed'), ['title' => $row->title_bn], 'bn'),
                changes: ['legal_open' => [! $open, $open]], meta: ['reason' => $note], business: false);

            return true;
        });
    }
}
