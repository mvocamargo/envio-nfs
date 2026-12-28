<?php

namespace App\Models;

use Database\Factories\SubmissionFileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * PDF de uma NF. O objeto fica no bucket privado; o download é por URL
 * assinada (A8).
 *
 * @property int $id
 * @property string $uuid
 * @property int $submission_id
 * @property int $submission_invoice_id
 * @property int $position
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property int $size
 * @property string $mime_type
 * @property string $sha256
 * @property string|null $s3_version_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Submission $submission
 * @property-read SubmissionInvoice $invoice
 */
class SubmissionFile extends Model
{
    /** @use HasFactory<SubmissionFileFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'submission_id',
        'position',
        'disk',
        'path',
        'original_name',
        'size',
        'mime_type',
        'sha256',
        's3_version_id',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['disk', 'path', 's3_version_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'size' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /**
     * @return BelongsTo<SubmissionInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SubmissionInvoice::class, 'submission_invoice_id');
    }

    public function tamanhoFormatado(): string
    {
        return (string) Number::fileSize($this->size, precision: 1);
    }
}
