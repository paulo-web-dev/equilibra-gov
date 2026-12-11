<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Results of the engine for a reviewed contract: one row per scenario and
| reference year, with the inputs used, the parameter id and the full result
| (calculation memory included) as JSON. Rows are append-only: a rerun adds
| a new run (run_uuid), it never rewrites an earlier result.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('contract_id');
            $table->uuid('run_uuid');
            $table->string('scenario', 20);
            $table->unsignedSmallInteger('reference_year');
            $table->foreignId('tax_parameter_id')->nullable()->constrained('parametros_tributarios')->restrictOnDelete();
            $table->string('normative_status', 30)->nullable();
            $table->boolean('calculable');
            $table->boolean('applicable')->nullable();
            $table->string('direction', 30)->nullable();
            $table->decimal('base_value', 15, 2)->nullable();
            $table->decimal('tax_variation_percent', 9, 4)->nullable();
            $table->decimal('tax_variation_amount', 15, 2)->nullable();
            $table->decimal('labor_variation_amount', 15, 2)->nullable();
            $table->decimal('variation_percent', 9, 4)->nullable();
            $table->decimal('variation_amount', 15, 2)->nullable();
            $table->json('inputs');
            $table->json('missing');    // inputs that prevented or limited the calculation
            $table->json('result')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign(['tenant_id', 'contract_id'])
                ->references(['tenant_id', 'id'])->on('contracts')
                ->cascadeOnDelete();

            $table->index(['tenant_id', 'contract_id', 'run_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analyses');
    }
};
