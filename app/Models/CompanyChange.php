<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Alteração da empresa: antes/depois (criptografados), quem, quando e IP.
 * Registro imutável.
 *
 * @property int $id
 * @property int $company_id
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property list<string> $changed_fields
 * @property array<string, mixed> $before
 * @property array<string, mixed> $after
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 */
class CompanyChange extends Model
{
    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'actor_type',
        'actor_id',
        'changed_fields',
        'before',
        'after',
        'ip_address',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('O histórico de alterações da empresa não pode ser alterado.');
        });

        static::deleting(function (): never {
            throw new LogicException('O histórico de alterações da empresa não pode ser excluído.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changed_fields' => 'array',
            'before' => 'encrypted:array',
            'after' => 'encrypted:array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
