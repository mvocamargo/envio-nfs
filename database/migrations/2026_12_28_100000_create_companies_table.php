<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Empresa do fornecedor (1:1 com users). `agency`, `account` e `pix_key`
     * são gravados criptografados pela aplicação (cast `encrypted`), por isso
     * são `text`.
     */
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // CNPJ numérico ou alfanumérico (A1), sem máscara e em maiúsculas.
            $table->string('cnpj', 14)->unique();
            $table->string('legal_name');
            $table->string('trade_name')->nullable();

            // Banco: código COMPE + ISPB quando vem da lista; só o nome quando é texto livre.
            $table->string('bank_code', 3)->nullable();
            $table->string('bank_ispb', 8)->nullable();
            $table->string('bank_name');
            $table->text('agency');
            $table->text('account');
            $table->string('account_type', 20);

            $table->string('pix_key_type', 20);
            $table->text('pix_key');

            // Declaração de titularidade (A16).
            $table->timestamp('bank_holder_declared_at')->nullable();
            $table->string('bank_holder_declaration_version', 50)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
