<?php

namespace App\Modules\FlatNotices\Support;

use App\Models\Business;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatNotices\Models\FlatNotice;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M50.05 The only writer of flat_notices: add, change, take off the board and put back; and who a notice is for. Added by hand (batch 31). */
final class Notices
{
    /** Buildings or blocks that flats stand in, for the picker. @return array<string, string> */
    public static function blocks(Business $business): array
    {
        return Flats::active($business)->pluck('block')->filter()->unique()->mapWithKeys(fn ($b) => [(string) $b => Display::digits((string) $b)])->all();
    }

    /** @param array<string, mixed> $data title, body, audience, block, from_on, until_on; for a new one form_key @throws FlatException block */
    public static function save(Business $business, ?FlatNotice $notice, array $data, string $userId): FlatNotice
    {
        return DB::transaction(function () use ($business, $notice, $data, $userId) {
            $block = $data['audience'] === FlatNotice::BLOCK ? (string) BanglaInput::digits((string) ($data['block'] ?? '')) : null;
            $keep = $notice?->block !== null && $notice->block === $block;
            $block === null || $keep || array_key_exists($block, self::blocks($business)) || throw new FlatException('block', [], 'block', 'flat_notices');
            $values = ['title' => trim((string) $data['title']), 'body' => trim((string) $data['body']), 'audience' => $data['audience'], 'block' => $block, 'from_on' => $data['from_on'], 'until_on' => $data['until_on'] ?? null ?: null];

            if ($notice === null) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ['flats.notice:'.$business->getKey()]);

                if (filled($data['form_key'] ?? null) && ($old = FlatNotice::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                    return $old;
                }

                $row = (new FlatNotice)->forceFill($values + ['business_id' => $business->getKey(), 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
                $row->save();
                self::log('created', $row);

                return $row;
            }

            $row = self::fresh($notice);
            $row->forceFill($values);
            $changed = array_values(array_intersect(array_keys($values), array_keys($row->getDirty())));

            if ($changed !== []) {
                $row->save();
                self::log('updated', $row, ['fields' => $changed]);
            }

            return $row;
        });
    }

    /** Off the board, or back on it. */
    public static function takeDown(FlatNotice $notice, bool $down): FlatNotice
    {
        return DB::transaction(function () use ($notice, $down) {
            $row = self::fresh($notice);

            if (($row->taken_down_at !== null) !== $down) {
                $row->forceFill(['taken_down_at' => $down ? now() : null])->save();
                self::log($down ? 'taken_down' : 'put_back', $row);
            }

            return $row;
        });
    }

    /** Whom it is for, once each. @return Collection<string, object{party: \App\Modules\Parties\Models\Party, sms_ok: bool, flats: list<string>, kinds: list<string>}> */
    public static function people(Business $business, FlatNotice $notice): Collection
    {
        if ($notice->audience === FlatNotice::OWING) {
            $owing = Charges::dues($business)->map(fn (object $r) => (string) $r->party?->getKey())->filter()->flip();

            return BuildingSms::people($business)->intersectByKeys($owing);
        }

        return BuildingSms::people($business, match ($notice->audience) {
            FlatNotice::OWNERS => fn (object $r) => $r->kind === FlatPerson::OWNER,
            FlatNotice::TENANTS => fn (object $r) => $r->kind === FlatPerson::TENANT,
            FlatNotice::BLOCK => fn (object $r) => self::inBlock($r->flat, (string) $notice->block),
            default => null,
        });
    }

    /** The words of the SMS to begin with: the name of the association, the title and as much of the notice as is short. */
    public static function sms(Business $business, FlatNotice $notice): string
    {
        return mb_substr(mb_substr((string) $business->name, 0, 25).': '.$notice->title.(mb_strlen($notice->body) <= 120 ? '। '.preg_replace('/\s+/u', ' ', $notice->body) : ''), 0, 300);
    }

    /** The words to copy into WhatsApp. */
    public static function text(Business $business, FlatNotice $notice): string
    {
        return $business->name."\n".__('flat_notices.singular').': '.$notice->title."\n".$notice->daysLabel()."\n\n".$notice->body;
    }

    private static function inBlock(Flat $flat, string $block): bool
    {
        return (string) $flat->block === $block;
    }

    private static function fresh(FlatNotice $notice): FlatNotice
    {
        return FlatNotice::query()->withoutGlobalScope('business')->whereKey($notice->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $event, FlatNotice $row, array $meta = []): void
    {
        Audit::record('community.building.notice.'.$event, $row, summary: __('flat_notices.audit.'.$event, ['title' => $row->title], 'bn'), meta: ['audience' => $row->audience] + $meta, business: (string) $row->business_id);
    }
}
