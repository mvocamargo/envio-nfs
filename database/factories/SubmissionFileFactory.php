<?php

namespace Database\Factories;

use App\Models\SubmissionFile;
use App\Models\SubmissionInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubmissionFile>
 */
class SubmissionFileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'submission_invoice_id' => SubmissionInvoice::factory(),
            'submission_id' => fn (array $atributos) => SubmissionInvoice::query()->findOrFail($atributos['submission_invoice_id'])->submission_id,
            'position' => 1,
            'disk' => 's3',
            'path' => 'invoices/'.now()->format('Y/m').'/'.Str::uuid().'/'.$uuid.'.pdf',
            'original_name' => 'nota.pdf',
            'size' => 1024,
            'mime_type' => 'application/pdf',
            'sha256' => hash('sha256', $uuid),
            's3_version_id' => null,
        ];
    }
}
