<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Global reference data (no tenant_id): the Brazilian municipalities as
| published by IBGE, used to find the IBGE code from the city + UF extracted
| from a contract. search_name is the name without accents, in lower case.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipalities', function (Blueprint $table) {
            $table->char('ibge_code', 7)->primary();
            $table->string('name', 100);
            $table->char('state', 2);
            $table->string('search_name', 100);

            $table->index(['state', 'search_name']);
            $table->index('search_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('municipalities');
    }
};
