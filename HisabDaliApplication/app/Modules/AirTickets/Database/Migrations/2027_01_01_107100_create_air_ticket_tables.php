<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.04 Air tickets of a travel agency (batch 27).
 *
 *  air_ticket_sales   what was sold in one go: customer, supplier, way, PNR,
 *                     and the voucher that stands for all of it;
 *  air_tickets        one ticket for one traveller, with what it cost, what
 *                     it was sold for, its days and its number;
 *  air_ticket_events  what happened to a ticket later: void, refund, other
 *                     days; each with its own sums and voucher.
 *
 * What was paid and what is owed is never kept here: it is read from the
 * books (1100 of the customer, 2010 of the supplier). Written only by
 * App\Modules\AirTickets\Support\Tickets and TicketChanges.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('air_ticket_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Nobody: paid at once by somebody without an account.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            // Airline, consolidator, or the agency's own BSP or portal account.
            $table->foreignUuid('supplier_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('airline_id')->constrained('airlines')->restrictOnDelete();
            $table->foreignUuid('group_id')->nullable()->constrained('travel_groups')->nullOnDelete();
            $table->string('kind', 10)->default('one_way'); // one_way, return, multi
            $table->string('from_place', 80);
            $table->string('to_place', 80);
            // The places between, for more than two ways.
            $table->string('via', 200)->nullable();
            $table->string('pnr', 20)->nullable();
            $table->date('issued_on');
            // The voucher of the tickets that stand; when all are void, the reversed one.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('note', 300)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'issued_on']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'supplier_id', 'issued_on']);
            $table->index('airline_id');
            $table->index('group_id');
        });

        Schema::create('air_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('sale_id')->constrained('air_ticket_sales')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->foreignUuid('traveller_id')->nullable()->constrained('travellers')->nullOnDelete();
            // As it stands on the ticket.
            $table->string('name', 120);
            $table->string('ticket_number', 20)->nullable();
            // Null: an open ticket without a day.
            $table->date('departs_on')->nullable();
            $table->date('returns_on')->nullable();
            // The parts of the buying price, when somebody types them; commission is what the airline leaves to the agency.
            $table->bigInteger('fare_paisa')->nullable();
            $table->bigInteger('tax_paisa')->nullable();
            $table->bigInteger('commission_paisa')->nullable();
            $table->bigInteger('cost_paisa');
            $table->bigInteger('price_paisa');
            $table->string('state', 10)->default('issued'); // issued, void, refunded, part
            // Compared with the sheet of the airline or BSP.
            $table->timestamp('matched_at')->nullable();
            $table->foreignUuid('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['sale_id', 'no']);
            $table->index(['business_id', 'state', 'departs_on']);
            $table->index(['business_id', 'ticket_number']);
            $table->index('traveller_id');
        });

        Schema::create('air_ticket_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('ticket_id')->constrained('air_tickets')->cascadeOnDelete();
            $table->string('kind', 10); // void, refund, change
            $table->date('day');
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            // refund: what the airline gives back, what the agency keeps, what it gives out of its own, and what the customer gets.
            $table->bigInteger('airline_paisa')->default(0);
            $table->bigInteger('charge_paisa')->default(0);
            $table->bigInteger('own_paisa')->default(0);
            $table->bigInteger('customer_paisa')->default(0);
            // Refund of a part: the rest of the ticket was used or can still be used.
            $table->boolean('part')->default(false);
            // change: the fee of the airline and what the customer pays for it.
            $table->bigInteger('cost_paisa')->default(0);
            $table->bigInteger('price_paisa')->default(0);
            // What the ticket said before and says since.
            $table->jsonb('was')->default('{}');
            $table->jsonb('became')->default('{}');
            $table->string('reason', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['ticket_id', 'kind']);
            $table->index(['business_id', 'kind', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE air_ticket_sales ADD CONSTRAINT air_ticket_sales_kind_check CHECK (kind IN ('one_way', 'return', 'multi'))");
            DB::statement("ALTER TABLE air_tickets ADD CONSTRAINT air_tickets_state_check CHECK (state IN ('issued', 'void', 'refunded', 'part'))");
            DB::statement('ALTER TABLE air_tickets ADD CONSTRAINT air_tickets_sums CHECK (cost_paisa > 0 AND price_paisa > 0)');
            DB::statement("ALTER TABLE air_ticket_events ADD CONSTRAINT air_ticket_events_kind_check CHECK (kind IN ('void', 'refund', 'change'))");
            DB::statement('ALTER TABLE air_ticket_events ADD CONSTRAINT air_ticket_events_sums CHECK (airline_paisa >= 0 AND charge_paisa >= 0 AND own_paisa >= 0 AND customer_paisa >= 0 AND cost_paisa >= 0 AND price_paisa >= 0 AND customer_paisa + charge_paisa = airline_paisa + own_paisa)');
            // The same ticket number is not sold twice while it stands.
            DB::statement("CREATE UNIQUE INDEX air_tickets_number_unique ON air_tickets (business_id, ticket_number) WHERE ticket_number IS NOT NULL AND state <> 'void'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('air_ticket_events');
        Schema::dropIfExists('air_tickets');
        Schema::dropIfExists('air_ticket_sales');
    }
};
