<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Runs before the users migration because users.tenant_id references it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);              // TenantType: orgao_publico | empresa
            $table->string('subtype', 30)->nullable(); // PublicBodySubtype, only for orgao_publico
            $table->string('legal_name');            // razão social
            $table->char('cnpj', 14)->unique();      // normalized, alphanumeric-ready
            $table->string('city');                  // município
            $table->char('ibge_city_code', 7)->nullable();
            $table->char('state', 2);                // UF
            $table->timestamps();

            $table->index(['type', 'subtype']);
            $table->index(['state', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
