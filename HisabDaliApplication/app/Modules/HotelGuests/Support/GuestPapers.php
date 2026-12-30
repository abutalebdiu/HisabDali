<?php

namespace App\Modules\HotelGuests\Support;

use App\Models\Business;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Models\HotelGuestPaper;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Audit\Audit;
use App\Support\Security\SensitiveData;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M69.03 The only writer of hotel_guest_papers: number, last day, visa and
 * up to two pictures of the identity paper of a guest who came. Writing and
 * looking ask PaperGate each time. A picture is drawn again as a smaller JPEG
 * (where it was taken is gone) and encrypted before it touches the private
 * disk; it has no public address. Every look is in the change log, never the
 * number itself or whose it is.
 *
 * purge() deletes for good what is kept longer after leaving than the
 * lawyer's opinion says, every night, also while the gate is shut. The row of
 * the guest book stays. On the pattern of TenantPapers. Added by hand
 * (batch 41).
 */
final class GuestPapers
{
    /**
     * @param  array{kind: string, number?: ?string, valid_until?: ?string, visa?: ?string, blind?: bool}  $data  an empty number leaves the one that is kept; blind: who writes may not see what is kept, so an empty last day or visa leaves it too
     * @param  array<string, UploadedFile>  $pictures  front, back
     * @param  list<string>  $drop  pictures to take away
     *
     * @throws GuestException shut, no_pictures, photo, empty, not_here
     */
    public static function save(Business $business, HotelGuest $guest, array $data, array $pictures, array $drop, string $userId): void
    {
        $gate = PaperGate::assertOpen($business);
        $pictures = array_intersect_key($pictures, HotelGuestPaper::PICTURES);
        $pictures === [] || $gate->pictures || throw self::no('no_pictures', array_key_first($pictures));
        $paths = [];

        try {
            foreach ($pictures as $kind => $file) {
                $paths[$kind] = self::store($file, (string) $business->getKey(), $kind);
            }

            DB::transaction(function () use ($business, $guest, $data, $paths, $drop, $userId) {
                $gate = PaperGate::assertOpen($business);
                $paths === [] || $gate->pictures || throw self::no('no_pictures');
                $guest = HotelGuest::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($guest->getKey())->lockForUpdate()->firstOrFail();
                $guest->in_at !== null || throw new GuestException('not_here');
                $row = HotelGuestPaper::query()->withoutGlobalScope('business')->where('guest_id', $guest->getKey())->lockForUpdate()->first()
                    ?? (new HotelGuestPaper)->forceFill(['business_id' => $business->getKey(), 'guest_id' => $guest->getKey(), 'created_by' => $userId]);
                $number = self::clean($data['number'] ?? null);

                // Another kind of paper needs its own number, and nothing of the one before stays: no picture of a passport under an NID.
                $other = $row->exists && $row->kind !== $data['kind'];
                $number !== null || ($row->exists && ! $other) || throw self::no('empty', 'number');
                $row->forceFill(['kind' => $data['kind'], 'keep_days' => min($gate->keep_days, $row->keep_days ?? $gate->keep_days)]);
                $number === null || $row->number = $number;
                $words = array_filter(['valid_until' => $data['valid_until'] ?? null, 'visa' => $data['visa'] ?? null], filled(...));
                $words += ! empty($data['blind']) && $row->exists && ! $other ? array_filter($row->words(), filled(...)) : [];
                $row->data = $words === [] ? null : (string) json_encode($words, JSON_UNESCAPED_UNICODE);
                $gone = [];

                foreach (HotelGuestPaper::PICTURES as $kind => $column) {
                    if (isset($paths[$kind]) || (($other || in_array($kind, $drop, true)) && $row->has($kind))) {
                        $gone[] = $row->getAttribute($column);
                        $row->forceFill([$column => $paths[$kind] ?? null]);
                    }
                }

                $row->save();
                // Which paper was looked at follows what was written.
                $guest->forceFill(['seen_kind' => $data['kind']])->save();
                self::later($gone);
                Audit::record('service.hotel.guest.paper_saved', $row, summary: __('hotel_papers.audit.saved', [], 'bn'), meta: ['fields' => [...($number === null ? [] : ['number']), ...array_keys($words), ...array_keys($paths)]], business: $business);
            });
        } catch (Throwable $e) {
            array_map(self::drop(...), $paths);

            throw $e;
        }
    }

    /** A look at the whole number: written down before it is shown. @throws GuestException shut */
    public static function number(Business $business, HotelGuestPaper $paper): string
    {
        PaperGate::assertOpen($business);
        self::seen($paper, 'number');

        return (string) $paper->number;
    }

    /** One picture; who asks was checked by the route. @throws GuestException shut */
    public static function show(Business $business, HotelGuestPaper $paper, string $kind): Response
    {
        PaperGate::assertOpen($business);
        $path = $paper->getAttribute(HotelGuestPaper::PICTURES[$kind] ?? '-');
        abort_unless(filled($path) && self::disk()->exists($path), 404);
        self::seen($paper, $kind);

        return response(SensitiveData::decrypt((string) self::disk()->get($path)), 200, [
            'Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline; filename="paper.jpg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** For good, also while the gate is shut. @param string $why asked, old, undone */
    public static function clear(HotelGuest $guest, string $why = 'asked'): bool
    {
        return DB::transaction(function () use ($guest, $why) {
            $row = HotelGuestPaper::query()->withoutGlobalScope('business')->where('guest_id', $guest->getKey())->lockForUpdate()->first();

            if ($row === null) {
                return false;
            }

            Audit::record('service.hotel.guest.paper_removed', $row, summary: __('hotel_papers.audit.removed', [], 'bn'), meta: ['why' => $why], business: (string) $row->business_id);
            self::later(self::paths($row));
            $row->delete();

            return true;
        });
    }

    /** Papers and files of guests that go altogether. @param list<string> $guestIds */
    public static function forget(array $guestIds): void
    {
        foreach (array_chunk($guestIds, 500) as $ids) {
            $rows = HotelGuestPaper::query()->withoutGlobalScope('business')->whereIn('guest_id', $ids)->get();
            self::later($rows->flatMap(self::paths(...))->all());
            HotelGuestPaper::query()->withoutGlobalScope('business')->whereKey($rows->modelKeys())->delete();
        }
    }

    /** The day a paper goes, or null while the guest is in the house. A shorter time in a later opinion counts for older papers too, a longer one does not. */
    public static function deleteOn(HotelGuestPaper $paper): ?string
    {
        $guest = $paper->guest;
        $left = $guest->out_at !== null ? $guest->out_at->setTimezone('Asia/Dhaka')->toDateString() : $guest->stay?->left_on?->toDateString();

        return $left === null ? null : CarbonImmutable::parse($left)->addDays(self::days($paper))->toDateString();
    }

    /** Days after leaving. */
    public static function days(HotelGuestPaper $paper): int
    {
        return min($paper->keep_days, HotelPaperGate::query()->latest()->latest('id')->value('keep_days') ?? $paper->keep_days);
    }

    /** Every night. @return int papers that went */
    public static function purge(?string $today = null): int
    {
        $today ??= GuestSettings::today();
        $gone = 0;
        // Written before coming, and the stay was called off since.
        \App\Support\Privacy\Retention::free(HotelStay::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->whereIn('state', [HotelStay::CANCELLED, HotelStay::NO_SHOW])->whereExists(fn ($q) => $q->selectRaw('1')->from('hotel_guests')->whereColumn('hotel_guests.stay_id', 'hotel_stays.id'))->get()->each(fn (HotelStay $s) => Guests::gone($s));

        \App\Support\Privacy\Retention::free(HotelGuestPaper::query()->withoutGlobalScope('business'), 'mobile_numbers', 'business_id')->with('guest.stay')->chunkById(200, function ($rows) use ($today, &$gone) {
            foreach ($rows as $row) {
                // One that fails does not hold up the others.
                try {
                    $on = self::deleteOn($row);
                    $gone += $on !== null && $on <= $today && self::clear($row->guest, 'old') ? 1 : 0;
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        return $gone;
    }

    /** "A 0123-4567" → "A01234567"; empty → null. */
    public static function clean(mixed $number): ?string
    {
        $number = is_string($number) ? mb_strtoupper((string) preg_replace('/[\s\-.\/]+/u', '', $number)) : '';

        return $number === '' ? null : $number;
    }

    private static function seen(HotelGuestPaper $paper, string $what): void
    {
        Audit::record('service.hotel.guest.paper_seen', $paper, summary: __('hotel_papers.audit.seen', [], 'bn'), meta: ['fields' => [$what]], business: (string) $paper->business_id);
    }

    private static function disk(): Filesystem
    {
        return SellerStores::disk();
    }

    /** @throws GuestException photo */
    private static function store(UploadedFile $file, string $businessId, string $field): string
    {
        $small = SellerStores::redraw((string) file_get_contents($file->getRealPath()), (int) GuestSettings::get('photo_side'));
        $path = 'businesses/'.$businessId.'/hotel_guests/'.Str::uuid7().'.enc';

        if ($small === null || ! self::disk()->put($path, SensitiveData::encrypt($small))) {
            throw self::no('photo', $field);
        }

        return $path;
    }

    /** @return list<?string> */
    private static function paths(HotelGuestPaper $row): array
    {
        return array_map(fn (string $c) => $row->getAttribute($c), array_values(HotelGuestPaper::PICTURES));
    }

    /** The files go when the step stands. @param list<?string> $paths */
    private static function later(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        $paths === [] || DB::afterCommit(fn () => array_map(self::drop(...), $paths));
    }

    private static function drop(string $path): void
    {
        self::disk()->delete($path);
    }

    private static function no(string $reason, string $field = 'form'): GuestException
    {
        return new GuestException($reason, [], $field, 'hotel_papers');
    }
}
