<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Administration in two levels:
 * - tenants get the client registration (sphere, population) and the plan,
 *   limits and subscription;
 * - users get the four profiles (super_admin without tenant; gestor,
 *   analista, leitor in a client), invitation and deactivation;
 * - audit_logs records who did what and when (per client).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('sphere', 20)->nullable()->after('subtype');         // GovernmentSphere
            $table->unsignedInteger('population')->nullable()->after('state');
            $table->string('plan', 30)->nullable()->after('population');        // SubscriptionPlan
            $table->unsignedInteger('max_users')->nullable()->after('plan');    // null = no limit
            $table->unsignedInteger('max_analyses_per_year')->nullable()->after('max_users');
            $table->date('subscription_starts_on')->nullable()->after('max_analyses_per_year');
            $table->date('subscription_ends_on')->nullable()->after('subscription_starts_on');
            $table->string('subscription_status', 20)->default('ativo')->after('subscription_ends_on'); // SubscriptionStatus

            $table->index(['subscription_status', 'subscription_ends_on']);
        });

        Schema::table('users', function (Blueprint $table) {
            // The super admin belongs to the platform, not to a client.
            $table->foreignId('tenant_id')->nullable()->change();
            $table->string('role', 20)->default('analista')->change();
            $table->timestamp('invited_at')->nullable()->after('onboarded_at');
            $table->foreignId('invited_by')->nullable()->after('invited_at')->constrained('users')->nullOnDelete();
            $table->timestamp('invitation_accepted_at')->nullable()->after('invited_by');
            $table->timestamp('deactivated_at')->nullable()->after('invitation_accepted_at');

            $table->index(['tenant_id', 'deactivated_at']);
        });

        // Until now every user of a client did everything: they become its managers
        // (the old "admin" too: the platform's super admin is a new, tenant-less user).
        DB::table('users')->whereIn('role', ['usuario', 'admin'])->update(['role' => 'gestor']);
        DB::table('users')->whereNull('invitation_accepted_at')->update(['invitation_accepted_at' => DB::raw('created_at')]);

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();         // who did it
            $table->foreignId('impersonator_id')->nullable()->constrained('users')->nullOnDelete(); // super admin "vendo como"
            $table->string('action', 40);                       // AuditAction
            $table->string('subject_type', 20)->nullable();     // usuario | cliente
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('description', 500);
            $table->json('changes')->nullable();                // {campo: {from, to}}
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'deactivated_at']);
            $table->dropConstrainedForeignId('invited_by');
            $table->dropColumn(['invited_at', 'invitation_accepted_at', 'deactivated_at']);
        });

        DB::table('users')->whereIn('role', ['gestor', 'analista', 'leitor'])->update(['role' => 'usuario']);
        DB::table('users')->where('role', 'super_admin')->update(['role' => 'admin']);

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['subscription_status', 'subscription_ends_on']);
            $table->dropColumn(['sphere', 'population', 'plan', 'max_users', 'max_analyses_per_year', 'subscription_starts_on', 'subscription_ends_on', 'subscription_status']);
        });
    }
};
