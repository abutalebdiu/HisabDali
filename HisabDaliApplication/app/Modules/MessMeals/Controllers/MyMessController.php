<?php

namespace App\Modules\MessMeals\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMeals\Requests\OwnMealRequest;
use App\Modules\MessMeals\Requests\OwnUsualRequest;
use App\Modules\MessMeals\Support\Meals;
use App\Modules\MessMeals\Support\MealWords;
use App\Modules\MessMeals\Support\OwnPage;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M54.02 The own page of a member (/panel/my_mess): the member is always the
 * one behind the login, no address takes an id of anybody. Added by hand (batch 33).
 */
class MyMessController extends Controller
{
    use MealPages;

    public function index(Request $request): View
    {
        $member = Mess::mine();

        if ($member === null) {
            return view('mess_meals::my_mess.nobody', ['manager' => OwnPage::manager(self::mess())]);
        }

        $month = self::monthOf($request);

        return view('mess_meals::my_mess.index', OwnPage::of(self::mess(), $member, $month) + self::around($month));
    }

    public function save(OwnMealRequest $request): RedirectResponse
    {
        return $this->mine(function (MessMember $member) use ($request) {
            $data = $request->values();
            Meals::own(self::mess(), $member, $data['day'], $data['own'], $data['guest'], (string) $request->user()->getKey());

            return __('my_mess.done.saved', ['day' => MealWords::day($data['day'])]);
        });
    }

    public function off(Request $request): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', ...FieldRules::planDate()], 'until' => ['required', ...FieldRules::planDate()]], attributes: (array) __('my_mess.fields'));

        return $this->mine(fn (MessMember $member) => __('my_mess.done.off', ['n' => Display::number(Meals::off(self::mess(), $member, $data['from'], $data['until'], (string) $request->user()->getKey()))]));
    }

    public function again(Request $request): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', ...FieldRules::planDate()], 'until' => ['required', ...FieldRules::planDate()]], attributes: (array) __('my_mess.fields'));

        return $this->mine(fn (MessMember $member) => Meals::usualAgain(self::mess(), $member, $data['from'], $data['until']) > 0 ? __('my_mess.done.again') : throw new \App\Modules\Mess\Support\MessException('mess_meals.errors.own_checked'));
    }

    public function usual(OwnUsualRequest $request): RedirectResponse
    {
        return $this->mine(function (MessMember $member) use ($request) {
            Meals::ownUsual(self::mess(), $member, $request->values(), (string) $request->user()->getKey());

            return __('my_mess.done.usual');
        });
    }

    /** @param \Closure(MessMember): string $do the words when it is done */
    private function mine(\Closure $do): RedirectResponse
    {
        $member = Mess::mine();
        abort_if($member === null, 403);

        return $this->trying(fn () => redirect()->route('panel.my_mess.index')->with('success', $do($member)));
    }
}
