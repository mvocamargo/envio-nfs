<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Support\Cnpj;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Empresa do fornecedor (1:1 com {@see User}).
 *
 * @property int $id
 * @property int $user_id
 * @property string $cnpj
 * @property string $legal_name
 * @property string|null $trade_name
 * @property string|null $bank_code
 * @property string|null $bank_ispb
 * @property string $bank_name
 * @property string $agency
 * @property string $account
 * @property AccountType $account_type
 * @property PixKeyType $pix_key_type
 * @property string $pix_key
 * @property Carbon|null $bank_holder_declared_at
 * @property string|null $bank_holder_declaration_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * Campos cuja mudança exige uma nova declaração de titularidade (A16).
     */
    public const CAMPOS_DA_DECLARACAO = [
        'cnpj',
        'bank_code',
        'bank_name',
        'agency',
        'account',
        'account_type',
        'pix_key_type',
        'pix_key',
    ];

    /**
     * Campos registrados em company_changes.
     */
    public const CAMPOS_AUDITADOS = [
        'cnpj',
        'legal_name',
        'trade_name',
        'bank_code',
        'bank_ispb',
        'bank_name',
        'agency',
        'account',
        'account_type',
        'pix_key_type',
        'pix_key',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'cnpj',
        'legal_name',
        'trade_name',
        'bank_code',
        'bank_ispb',
        'bank_name',
        'agency',
        'account',
        'account_type',
        'pix_key_type',
        'pix_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'agency' => 'encrypted',
            'account' => 'encrypted',
            'pix_key' => 'encrypted',
            'account_type' => AccountType::class,
            'pix_key_type' => PixKeyType::class,
            'bank_holder_declared_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CompanyChange, $this>
     */
    public function historico(): HasMany
    {
        return $this->hasMany(CompanyChange::class);
    }

    public function cnpjFormatado(): string
    {
        return Cnpj::formatar($this->cnpj);
    }

    /**
     * Conta com só os 3 últimos caracteres visíveis (ex.: "•••••89-0").
     */
    public static function mascarar(string $valor, int $visiveis = 3): string
    {
        $tamanho = mb_strlen($valor);

        return $tamanho <= $visiveis
            ? str_repeat('•', $tamanho)
            : str_repeat('•', $tamanho - $visiveis).mb_substr($valor, -$visiveis);
    }

    public function contaMascarada(): string
    {
        return self::mascarar($this->account);
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function envios(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function bancoRotulo(): string
    {
        return $this->bank_code === null ? $this->bank_name : $this->bank_code.' · '.$this->bank_name;
    }
}
