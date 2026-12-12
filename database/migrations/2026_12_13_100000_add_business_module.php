<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Business module (private companies executing public contracts):
| - tenants: the company's own tax profile (regime informed by the company,
|   CNAE and the Receita Federal snapshot) and a limit of contracts registered;
| - contracts: the contracting public body, the employees allocated and the
|   PIS/Cofins regime of the revenue (lucro real with cumulative revenue,
|   art. 10 da Lei 10.833/2003 — an input the engine already supports);
| - contractor_claims: the company's request (art. 376) or reply to a
|   reduction (art. 375) for a contract, with its editable fields and the
|   follow-up (status, protocol, dates, history).
| The old plan "empresa" becomes "empresa_pro".
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('tax_regime', 30)->nullable()->after('population');
            $table->string('cnae_code', 10)->nullable()->after('tax_regime');
            $table->string('cnae_description')->nullable()->after('cnae_code');
            $table->json('registry')->nullable()->after('cnae_description');
            $table->unsignedInteger('max_contracts')->nullable()->after('max_analyses_per_year');
        });

        Schema::table('contracts', function (Blueprint $table) {
            $table->string('contracting_party_name')->nullable()->after('supplier_id');
            $table->string('contracting_party_cnpj', 14)->nullable()->after('contracting_party_name');
            $table->unsignedInteger('employee_count')->nullable()->after('has_employee');
            $table->boolean('real_profit_cumulative_revenue')->nullable()->after('employee_count');
        });

        Schema::create('contractor_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('contract_id');
            $table->string('kind', 30);                 // ClaimKind
            $table->string('status', 20);               // ClaimStatus
            $table->json('fields');                     // editable texts of the document
            $table->date('notified_on')->nullable();    // reduction: notice from the public body
            $table->date('response_due_on')->nullable(); // reduction: deadline set by the public body
            $table->date('filed_on')->nullable();
            $table->string('protocol_number', 100)->nullable();
            $table->date('decided_on')->nullable();
            $table->text('notes')->nullable();
            $table->json('history');                    // [{status, at, user_id, user, note}]
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign(['tenant_id', 'contract_id'])->references(['tenant_id', 'id'])->on('contracts')->restrictOnDelete();
            $table->unique(['tenant_id', 'contract_id', 'kind']);
            $table->index(['tenant_id', 'status']);
        });

        DB::table('tenants')->where('plan', 'empresa')->update(['plan' => 'empresa_pro']);
    }

    public function down(): void
    {
        DB::table('tenants')->whereIn('plan', ['empresa_gratuito', 'empresa_pro', 'empresa_terceirizacao'])->update(['plan' => 'empresa']);

        Schema::dropIfExists('contractor_claims');

        Schema::table('contracts', function (Blueprint $table) {
            $table->dropColumn(['contracting_party_name', 'contracting_party_cnpj', 'employee_count', 'real_profit_cumulative_revenue']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['tax_regime', 'cnae_code', 'cnae_description', 'registry', 'max_contracts']);
        });
    }
};
