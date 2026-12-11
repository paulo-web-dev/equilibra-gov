<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Contracts can now start as AI-extracted drafts (status "rascunho"): while in
| draft, the working values live in extracted_fields and the identifying
| columns stay empty; they are filled and required on review ("conferido").
| Existing (manually typed) contracts are reviewed by definition.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->unsignedBigInteger('supplier_id')->nullable()->change();
            $table->string('number', 50)->nullable()->change();
            $table->text('object')->nullable()->change();
            $table->string('category', 40)->nullable()->change();
            $table->decimal('total_value', 15, 2)->nullable()->change();
            $table->date('starts_on')->nullable()->change();

            $table->string('status', 20)->default('conferido')->after('supplier_id');
            $table->decimal('balance_value', 15, 2)->nullable()->after('monthly_value'); // saldo a executar
            $table->date('proposal_date')->nullable()->after('signed_on');
            $table->char('ibge_city_code', 7)->nullable();                // município da prestação
            $table->string('city')->nullable();
            $table->char('state', 2)->nullable();
            $table->decimal('iss_rate', 7, 4)->nullable();                 // %
            $table->decimal('materials_share', 7, 4)->nullable();          // % dos custos diretos
            $table->decimal('labor_share', 7, 4)->nullable();              // % do preço
            $table->decimal('cct_weekly_hours', 5, 2)->nullable();
            $table->decimal('cct_monthly_divisor', 7, 2)->nullable();
            $table->text('adjustment_clause')->nullable();                 // reajuste
            $table->text('revision_clause')->nullable();                   // revisão / reequilíbrio
            $table->text('risk_matrix_clause')->nullable();                // matriz de risco
            $table->boolean('tax_risk_assigned_to_contractor')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();

            // Lets child tables reference (tenant_id, contract_id) with a composite FK.
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropUnique(['tenant_id', 'id']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'status', 'balance_value', 'proposal_date', 'ibge_city_code', 'city', 'state', 'iss_rate',
                'materials_share', 'labor_share', 'cct_weekly_hours', 'cct_monthly_divisor',
                'adjustment_clause', 'revision_clause', 'risk_matrix_clause',
                'tax_risk_assigned_to_contractor', 'reviewed_at',
            ]);
        });
    }
};
