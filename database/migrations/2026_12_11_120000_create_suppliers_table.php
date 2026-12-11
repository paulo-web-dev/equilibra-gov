<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suppliers (fornecedores) registered by a tenant. The same company may be a
 * supplier of many tenants, so CNPJ is unique per tenant, not globally.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->char('cnpj', 14);                          // normalized, alphanumeric-ready
            $table->string('legal_name');                      // razão social
            $table->string('trade_name')->nullable();          // nome fantasia
            $table->string('tax_regime', 30)->nullable();      // TaxRegime (null = não informado)
            $table->boolean('opts_regular_ibs_cbs')->nullable(); // Simples optante pelo regime regular de IBS/CBS
            $table->string('city')->nullable();
            $table->char('state', 2)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'cnpj']);
            // Target of the composite FK on contracts: guarantees a contract
            // can only point to a supplier of its own tenant.
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'legal_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
