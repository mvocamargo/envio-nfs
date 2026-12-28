<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Situação do e-mail de confirmação do envio (A13). O e-mail é só um
     * aviso: falhar nele não invalida o envio.
     */
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->timestamp('email_sent_at')->nullable()->after('user_agent');
            $table->timestamp('email_failed_at')->nullable()->after('email_sent_at');
            $table->unsignedSmallInteger('email_attempts')->default(0)->after('email_failed_at');
            $table->text('email_last_error')->nullable()->after('email_attempts');

            $table->index('email_failed_at');
        });
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropIndex(['email_failed_at']);
            $table->dropColumn(['email_sent_at', 'email_failed_at', 'email_attempts', 'email_last_error']);
        });
    }
};
