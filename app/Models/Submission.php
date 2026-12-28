<?php

namespace App\Models;

use App\Support\Dinheiro;
use Database\Factories\SubmissionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Envio de faturamento (A15): 1 a 5 NFs, cada uma com os seus PDFs.
 *
 * Os modelos Submission* são da T3; o painel (T5c) só os lê.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property int $company_id
 * @property string $protocol
 * @property Carbon $reference_month
 * @property string $total_amount
 * @property array<string, mixed> $company_snapshot
 * @property string $idempotency_key
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $email_sent_at
 * @property Carbon|null $email_failed_at
 * @property int $email_attempts
 * @property string|null $email_last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $user
 * @property-read Company $company
 * @property-read Collection<int, SubmissionInvoice> $invoices
 * @property-read Collection<int, SubmissionFile> $files
 */
class Submission extends Model
{
    /** @use HasFactory<SubmissionFactory> */
    use HasFactory;

    // Exclusão pelo painel é só lógica (T5c); o registro fiscal não some.
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'user_id',
        'company_id',
        'protocol',
        'reference_month',
        'total_amount',
        'company_snapshot',
        'idempotency_key',
        'ip_address',
        'user_agent',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = ['company_snapshot', 'idempotency_key'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reference_month' => 'date',
            'total_amount' => 'decimal:2',
            'company_snapshot' => 'encrypted:array',
            'email_sent_at' => 'datetime',
            'email_failed_at' => 'datetime',
            'email_attempts' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<SubmissionInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(SubmissionInvoice::class)->orderBy('position');
    }

    /**
     * @return HasMany<SubmissionFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(SubmissionFile::class);
    }

    /**
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    public function scopeDoUsuario(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function mesReferenciaRotulo(): string
    {
        return $this->reference_month->locale('pt_BR')->translatedFormat('F/Y');
    }

    public function totalFormatado(): string
    {
        return Dinheiro::formatar(Dinheiro::centavos($this->total_amount));
    }
}
