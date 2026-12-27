<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fornecedores entram só pelo Google Workspace (A2): identificados por
     * `google_id`, sem senha.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('id');
            $table->string('avatar', 2048)->nullable()->after('email_verified_at');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Usuários criados pelo Google não têm senha; um hash vazio não autentica ninguém.
        DB::table('users')->whereNull('password')->update(['password' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn(['google_id', 'avatar', 'last_login_at']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
