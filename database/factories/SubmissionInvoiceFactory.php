<?php

namespace Database\Factories;

use App\Models\Submission;
use App\Models\SubmissionInvoice;
use App\Support\NumeroNota;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubmissionInvoice>
 */
class SubmissionInvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $numero = (string) fake()->unique()->numerify('######');

        return [
            'submission_id' => Submission::factory(),
            'position' => 1,
            'number' => $numero,
            'number_normalized' => NumeroNota::normalizar($numero),
            'amount' => '1000.00',
        ];
    }
}
