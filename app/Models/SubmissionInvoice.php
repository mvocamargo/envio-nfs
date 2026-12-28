<?php

namespace App\Models;

use App\Support\Dinheiro;
use Database\Factories\SubmissionInvoiceFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * NF de um envio, com número, valor e posição na lista.
 *
 * @property int $id
 * @property int $submission_id
 * @property int $position
 * @property string $number
 * @property string $number_normalized
 * @property string $amount
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Submission $submission
 * @property-read Collection<int, SubmissionFile> $files
 */
class SubmissionInvoice extends Model
{
    /** @use HasFactory<SubmissionInvoiceFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'position',
        'number',
        'number_normalized',
        'amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Submission, $this>
     */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /**
     * @return HasMany<SubmissionFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(SubmissionFile::class)->orderBy('position');
    }

    public function valorFormatado(): string
    {
        return Dinheiro::formatar(Dinheiro::centavos($this->amount));
    }
}
