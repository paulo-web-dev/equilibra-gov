<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Per-municipality rules used by the calculation engine. Global reference
| data, like parametros_tributarios: the rule belongs to the municipality,
| not to the tenant that analyses the contract.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametros_municipais', function (Blueprint $table) {
            $table->id();
            $table->char('ibge_city_code', 7)->unique();
            $table->string('city');
            $table->char('state', 2);
            // ISS charged on a price that includes IBS/CBS during the transition ("ISS com").
            $table->boolean('iss_includes_ibs_cbs')->default(true);
            $table->boolean('iss_rule_confirmed')->default(false);
            $table->string('legal_source', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametros_municipais');
    }
};
