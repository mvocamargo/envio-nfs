<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Submission;
use App\Services\Envios\RegistroDeEnvios;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Envio sem PDFs gravados no disco: para testes de listagem e autorização.
 *
 * @extends Factory<Submission>
 */
class SubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'company_id' => Company::factory(),
            'user_id' => fn (array $atributos) => Company::query()->findOrFail($atributos['company_id'])->user_id,
            'protocol' => now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'reference_month' => now()->startOfMonth()->toDateString(),
            'total_amount' => '1000.00',
            'company_snapshot' => fn (array $atributos) => RegistroDeEnvios::snapshot(Company::query()->findOrFail($atributos['company_id'])),
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
