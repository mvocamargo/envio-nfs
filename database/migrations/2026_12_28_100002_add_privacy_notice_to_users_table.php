<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aceite do aviso de privacidade (H3): quando e qual versão do texto.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('privacy_notice_accepted_at')->nullable()->after('last_login_at');
            $table->string('privacy_notice_version', 50)->nullable()->after('privacy_notice_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['privacy_notice_accepted_at', 'privacy_notice_version']);
        });
    }
};
