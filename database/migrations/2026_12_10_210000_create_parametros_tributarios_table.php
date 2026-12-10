<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax parameters for the IBS/CBS transition (LC 214/2025). Global reference
 * data shared by all tenants: no tenant_id by design.
 *
 * Rates are stored as percentages with 4 decimal places (10.4000 = 10,4%).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametros_tributarios', function (Blueprint $table) {
            $table->id();
            $table->string('scenario', 20);                  // TaxScenario: principal | alternativo
            $table->string('description');
            $table->date('valid_from');                      // vigência início
            $table->date('valid_until')->nullable();         // vigência fim (null = em aberto)
            $table->decimal('cbs_rate', 7, 4);               // alíquota CBS (%)
            $table->decimal('ibs_rate', 7, 4);               // alíquota IBS (%)
            $table->decimal('government_purchase_reducer', 7, 4); // redutor de compras governamentais (%)
            $table->string('normative_status', 30);          // NormativeStatus
            $table->text('legal_source');                    // fonte normativa
            $table->timestamps();

            $table->unique(['scenario', 'valid_from']);
            $table->index(['scenario', 'valid_from', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametros_tributarios');
    }
};
