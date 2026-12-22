<?php

namespace App\Modules\ShopOrders\Support;

use App\Models\User;
use App\Modules\ShopOrders\Models\CartLine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M17.01 Where the buyer's bag is kept: key => quantity (ShopBag says what
 * it means). A visitor's bag is in the session. A signed-in buyer's is in
 * cart_lines, the same on every device; what a visitor put in before
 * signing in moves over the first time it is asked for. Added by hand
 * (batch 13).
 */
final class Cart
{
    public const SESSION = 'shop.cart';

    /** @return array<string, int|string> a sample's quantity is a whole number, a seller's product has three decimals */
    public static function items(): array
    {
        $user = self::user();

        if ($user === null) {
            return (array) session(self::SESSION, []);
        }

        self::bringOver($user);

        return CartLine::query()->where('user_id', $user->getKey())->orderBy('created_at')->orderBy('id')->get()
            ->mapWithKeys(fn (CartLine $l) => [$l->line_key => str_contains($l->line_key, '~') ? (string) $l->qty : (int) $l->qty])->all();
    }

    /** The quantity of one line; null takes it out. */
    public static function put(string $key, int|string|null $qty): void
    {
        $user = self::user();

        if ($user !== null) {
            self::bringOver($user);
            $qty === null ? self::remove([$key]) : self::save($user, $key, $qty);

            return;
        }

        // An old line keeps its place in the list.
        $qty === null ? self::remove([$key]) : session([self::SESSION => array_replace((array) session(self::SESSION, []), [$key => $qty])]);
    }

    /** @param list<string> $keys */
    public static function remove(array $keys): void
    {
        if (($user = self::user()) !== null) {
            CartLine::query()->where('user_id', $user->getKey())->whereIn('line_key', $keys)->delete();

            return;
        }

        session([self::SESSION => array_diff_key((array) session(self::SESSION, []), array_flip($keys))]);
    }

    /** How many lines, for the number on the bag's button. */
    public static function count(): int
    {
        $user = self::user();

        if ($user === null) {
            return count((array) session(self::SESSION, []));
        }

        self::bringOver($user);

        return CartLine::query()->where('user_id', $user->getKey())->count();
    }

    public static function full(): bool
    {
        return self::count() >= (int) config('hisabdali.shop_orders.cart_lines');
    }

    /** What was in this browser's bag before signing in; the newer quantity of a product counts. */
    private static function bringOver(User $user): void
    {
        $items = (array) session(self::SESSION, []);

        if ($items === []) {
            return;
        }

        foreach (array_slice($items, 0, (int) config('hisabdali.shop_orders.cart_lines'), true) as $key => $qty) {
            if (is_numeric($qty) && $qty > 0) {
                self::save($user, (string) $key, $qty);
            }
        }

        session()->forget(self::SESSION);
    }

    private static function save(User $user, string $key, int|string $qty): void
    {
        // One statement, so two devices adding the same product at once never clash.
        DB::table('cart_lines')->upsert([
            'id' => (string) Str::uuid7(), 'user_id' => $user->getKey(), 'line_key' => $key, 'qty' => (string) $qty,
            'created_at' => now(), 'updated_at' => now(),
        ], ['user_id', 'line_key'], ['qty', 'updated_at']);
    }

    private static function user(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }
}
