<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Models\UsedPhonePaper;
use App\Support\Audit\Audit;
use App\Support\Security\SensitiveData;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M63.04 The only writer of used_phone_papers: the NID number and one picture
 * of who sold a used phone, only while the shop has chosen to keep them and
 * only when the seller was told. The number is encrypted and shown as its last
 * four; the picture is drawn again (where it was taken is gone) and encrypted
 * before it touches the private disk. It has no public address, every look is
 * written down, and it goes by itself some months after the buying (run()),
 * on a press, and with the person. The change log never holds a number or a
 * name. Added by hand (batch 38).
 */
final class SellerPapers
{
    /** Drawn again, encrypted and put on the private disk; the path. @throws PhoneShopException photo */
    public static function keepPhoto(Business $b, ?UploadedFile $file): ?string
    {
        if ($file === null || ! UsedSettings::keepsPapers($b)) {
            return null;
        }

        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) UsedSettings::get('photo_side'));
        $path = 'businesses/'.$b->getKey().'/used_phones/'.Str::uuid7().'.enc';

        if ($small === null || ! SellerStores::disk()->put($path, SensitiveData::encrypt($small))) {
            throw new PhoneShopException('used_papers.photo', [], 'photo');
        }

        return $path;
    }

    /** Beside a phone that is being bought, or later. Nothing is kept when the shop does not want it or the seller was not told. @param array{nid: ?string, told: bool} $data @throws PhoneShopException told */
    public static function write(Business $b, UsedPhone $phone, array $data, ?string $photoPath, string $userId): ?UsedPhonePaper
    {
        if (! UsedSettings::keepsPapers($b) || (blank($data['nid']) && $photoPath === null)) {
            return null;
        }

        $data['told'] || throw new PhoneShopException('used_papers.told', [], 'told');

        return DB::transaction(function () use ($b, $phone, $data, $photoPath, $userId) {
            UsedBook::lock($b);
            $row = UsedPhonePaper::query()->withoutGlobalScope('business')->where('used_phone_id', $phone->getKey())->lockForUpdate()->first() ?? new UsedPhonePaper;
            $old = $photoPath === null ? null : $row->photo_path;
            $row->forceFill(['business_id' => $b->getKey(), 'used_phone_id' => $phone->getKey(), 'party_id' => $phone->party_id, 'told_at' => now(), 'bought_on' => $phone->bought_on->toDateString(), 'created_by' => $row->created_by ?? $userId] + ($photoPath === null ? [] : ['photo_path' => $photoPath]));

            if (filled($data['nid'])) {
                $row->nid = (string) $data['nid'];
            }

            $row->save();
            self::later([$old]);
            Audit::record('commerce.phone_shop.used_paper.saved', $row, summary: (string) __('used_papers.audit.saved', [], 'bn'), meta: ['fields' => array_values(array_filter([filled($data['nid']) ? 'nid' : null, $photoPath === null ? null : 'photo']))], business: $b);

            return $row;
        });
    }

    /** A look at the whole number or the picture. */
    public static function seen(UsedPhonePaper $paper, string $what): void
    {
        Audit::record('commerce.phone_shop.used_paper.seen', $paper, summary: (string) __('used_papers.audit.seen', [], 'bn'), meta: ['fields' => [$what]], business: (string) $paper->business_id);
    }

    /** The caller has checked who asks. */
    public static function show(UsedPhonePaper $paper): Response
    {
        abort_unless(filled($paper->photo_path) && SellerStores::disk()->exists($paper->photo_path), 404);
        self::seen($paper, 'photo');

        return response(SensitiveData::decrypt((string) SellerStores::disk()->get($paper->photo_path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** For good. @param string $why asked or old */
    public static function clear(UsedPhonePaper $paper, string $why): void
    {
        DB::transaction(function () use ($paper, $why) {
            Audit::record('commerce.phone_shop.used_paper.removed', $paper, summary: (string) __('used_papers.audit.removed', [], 'bn'), meta: ['why' => $why], business: (string) $paper->business_id);
            self::later([$paper->photo_path]);
            $paper->delete();
        });
    }

    /** The day a paper goes by itself. */
    public static function goesOn(Business $b, UsedPhonePaper $paper): string
    {
        return CarbonImmutable::parse($paper->bought_on)->addMonthsNoOverflow(UsedSettings::of($b)['paper_months'])->toDateString();
    }

    /** Every night: papers whose months are over, and those of people who are gone. @return int how many */
    public static function run(): int
    {
        $gone = 0;

        \App\Support\Privacy\Retention::free(Business::query(), 'mobile_numbers', 'id')->whereIn('id', DB::table('used_phone_papers')->select('business_id'))->orderBy('id')->chunkById(100, function ($businesses) use (&$gone) {
            foreach ($businesses as $b) {
                $before = CarbonImmutable::now('Asia/Dhaka')->subMonthsNoOverflow(UsedSettings::of($b)['paper_months'])->toDateString();
                $old = UsedPhonePaper::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where(fn ($q) => $q->where('bought_on', '<=', $before)->orWhereNull('party_id'))->get();
                $old->each(fn (UsedPhonePaper $p) => self::clear($p, 'old'));
                $gone += $old->count();
            }
        });

        return $gone;
    }

    /** Papers of the closed businesses of somebody whose account goes. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        $rows = UsedPhonePaper::query()->withoutGlobalScope('business')->whereIn('business_id', clone $closed)->get();
        self::later($rows->pluck('photo_path')->all());
        UsedPhonePaper::query()->withoutGlobalScope('business')->whereKey($rows->modelKeys())->delete();
        DB::table('used_phones')->whereIn('business_id', clone $closed)->update(['note' => null, 'trouble' => null, 'party_id' => null]);
        DB::table('used_phone_exchanges')->whereIn('business_id', clone $closed)->update(['undone_reason' => null, 'party_id' => null]);
    }

    /** The files go when the step stands. @param list<?string> $paths */
    private static function later(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        $paths === [] || DB::afterCommit(fn () => array_map(self::drop(...), $paths));
    }

    public static function drop(?string $path): void
    {
        $path === null || $path === '' || SellerStores::disk()->delete($path);
    }
}
