<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Envio de faturamento (A15): um envio tem de 1 a 5 NFs e cada NF tem os
     * seus PDFs. O envio guarda uma cópia criptografada dos dados da empresa
     * no momento do envio (`company_snapshot`), que não muda se a empresa
     * mudar depois.
     */
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            // Registro fiscal: não some junto com o usuário ou a empresa.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();

            // Protocolo legível mostrado ao fornecedor (A4).
            $table->string('protocol', 20)->unique();

            // Mês de referência: sempre o dia 1º do mês.
            $table->date('reference_month');
            $table->decimal('total_amount', 14, 2);

            // Dados da empresa no momento do envio, criptografados (A4).
            $table->text('company_snapshot');

            // Idempotência (A6): o mesmo token do mesmo fornecedor gera um envio só.
            $table->string('idempotency_key', 64);
            $table->unique(['user_id', 'idempotency_key']);

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'reference_month']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('submission_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');

            // Número como o fornecedor digitou e normalizado (maiúsculas, sem
            // espaços) para achar números repetidos.
            $table->string('number', 60);
            $table->string('number_normalized', 60);
            $table->decimal('amount', 14, 2);
            $table->timestamps();

            $table->unique(['submission_id', 'position']);
            $table->unique(['submission_id', 'number_normalized']);
            $table->index('number_normalized');
        });

        Schema::create('submission_files', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');

            $table->string('disk', 30);
            $table->string('path')->unique();
            $table->string('original_name');
            $table->unsignedBigInteger('size');
            $table->string('mime_type', 100);
            $table->char('sha256', 64);
            $table->string('s3_version_id')->nullable();
            $table->timestamps();

            $table->unique(['submission_invoice_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_files');
        Schema::dropIfExists('submission_invoices');
        Schema::dropIfExists('submissions');
    }
};
