<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // UserRole: usuario | admin (admin edits the global tax and municipal parameters).
            $table->string('role', 20)->default('usuario')->after('password');
        });

        // History of the global parameters (parametros_tributarios, parametros_municipais):
        // global like them, so no tenant_id.
        Schema::create('parameter_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('parameter_table', 40);
            $table->unsignedBigInteger('parameter_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);          // criado | alterado
            $table->json('changes');               // {campo: {from, to}}
            $table->timestamp('created_at')->nullable();

            $table->index(['parameter_table', 'parameter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parameter_revisions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
