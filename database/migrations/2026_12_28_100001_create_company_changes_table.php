<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Histórico de alterações da empresa. `before` e `after` guardam só os
     * campos alterados e são criptografados (contêm dados bancários).
     */
    public function up(): void
    {
        Schema::create('company_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->nullableMorphs('actor');
            $table->json('changed_fields');
            $table->text('before');
            $table->text('after');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_changes');
    }
};
