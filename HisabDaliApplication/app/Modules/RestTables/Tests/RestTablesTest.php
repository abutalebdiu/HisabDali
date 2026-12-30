<?php

namespace App\Modules\RestTables\Tests;

use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestOrders\Tests\RestSetup;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\RestTables\Support\Tables;
use App\Modules\RestWaiters\Models\RestWaiter;
use Tests\TestCase;

/** M82.02 Tables and waiters. Added by hand (batch 46). */
class RestTablesTest extends TestCase
{
    use RestSetup;

    public function test_many_tables_at_one_press_and_none_twice(): void
    {
        $form = ['from' => '১', 'to' => '১২', 'place' => 'নিচতলা', 'seats' => '৪'];
        $this->post(route('panel.rest_tables.many.store'), $form)->assertRedirect(route('panel.rest_tables.index'));
        $this->post(route('panel.rest_tables.many.store'), $form)->assertRedirect(route('panel.rest_tables.index'));
        $this->assertSame(array_map(strval(...), range(1, 12)), Tables::all($this->business)->pluck('name')->all());
        // The same number on the roof is another table.
        $this->post(route('panel.rest_tables.store'), ['name' => '১', 'place' => 'ছাদ', 'seats' => ''])->assertSessionHasNoErrors();
        $this->post(route('panel.rest_tables.store'), ['name' => '1', 'place' => 'ছাদ'])->assertSessionHasErrors('name');
        $this->post(route('panel.rest_tables.many.store'), ['from' => 'A1', 'to' => 'B4'])->assertSessionHasErrors('to');
        $this->assertSame(13, RestTable::query()->count());
        $this->put(route('panel.rest_tables.update', $this->tables[1]), ['name' => 'জানালার পাশে', 'place' => 'নিচতলা', 'seats' => '৬'])->assertSessionHasNoErrors();
        $this->assertSame([6, 'জানালার পাশে'], [$this->tables[1]->fresh()->seats, $this->tables[1]->fresh()->title()]);
    }

    public function test_a_busy_table_is_not_switched_off(): void
    {
        $order = $this->order();
        $this->post(route('panel.rest_tables.state', $this->tables[1]), ['on' => 0])->assertSessionHasErrors('form');
        Orders::cancel($order, 'ভুল');
        $this->post(route('panel.rest_tables.state', $this->tables[1]), ['on' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->tables[1]->fresh()->is_active);
        $this->get(route('panel.rest_tables.index'))->assertOk()->assertSee('বন্ধ রাখা টেবিল (১)');
    }

    public function test_a_waiter_is_a_name_and_at_most_one_user(): void
    {
        $this->post(route('panel.rest_waiters.store'), ['name' => 'করিম', 'user_id' => (string) $this->user->id])->assertRedirect(route('panel.rest_waiters.index'));
        $this->post(route('panel.rest_waiters.store'), ['name' => 'সেলিম', 'user_id' => (string) $this->user->id])->assertSessionHasErrors('user_id');
        $this->post(route('panel.rest_waiters.store'), ['name' => ' '])->assertSessionHasErrors('name');
        $waiter = RestWaiter::query()->sole();
        $this->post(route('panel.rest_waiters.state', $waiter), ['on' => 0])->assertSessionHasNoErrors();
        $this->get(route('panel.rest_waiters.index'))->assertOk()->assertSee('করিম');
        $this->assertFalse($waiter->fresh()->is_active);
    }
}
