<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contracts between a tenant and its suppliers. Money is decimal(15,2) and
 * handled as strings with bcmath; dates are calendar dates (DateOnly cast).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->string('number', 50);                         // número do contrato
            $table->string('procurement_process', 50)->nullable(); // processo administrativo / licitatório
            $table->string('pncp_control_number', 50)->nullable(); // número de controle PNCP
            $table->text('object');                               // objeto
            $table->string('category', 40);                       // ContractCategory
            $table->decimal('total_value', 15, 2);                // valor global
            $table->decimal('monthly_value', 15, 2)->nullable();  // valor mensal (contratos contínuos)
            $table->date('signed_on')->nullable();                // data de assinatura
            $table->date('starts_on');                            // vigência início
            $table->date('ends_on')->nullable();                  // vigência fim (null = indeterminado)
            $table->timestamps();

            // Composite FK: the supplier must belong to the same tenant.
            $table->foreign(['tenant_id', 'supplier_id'])
                ->references(['tenant_id', 'id'])->on('suppliers')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'supplier_id']);
            $table->index(['tenant_id', 'category']);
            $table->index(['tenant_id', 'starts_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contracts');
    }
};
