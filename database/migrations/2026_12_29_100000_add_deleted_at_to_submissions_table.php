<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Soft delete de envio pelo painel (T5c): o envio sai das listas, mas o
     * registro, as NFs e os PDFs continuam guardados (sem exclusão física).
     */
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
