<?php

namespace App\Models;

use App\Support\TextoVersionado;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Fornecedor autenticado pelo Google Workspace.
 *
 * @property int $id
 * @property string|null $google_id
 * @property string $name
 * @property string $email
 * @property string|null $avatar
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $last_login_at
 * @property Carbon|null $privacy_notice_accepted_at
 * @property string|null $privacy_notice_version
 * @property-read Company|null $company
 */
#[Fillable(['google_id', 'name', 'email', 'avatar', 'email_verified_at', 'last_login_at', 'password'])]
#[Hidden(['google_id', 'password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'privacy_notice_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasOne<Company, $this>
     */
    public function company(): HasOne
    {
        return $this->hasOne(Company::class);
    }

    /**
     * Se o usuário já aceitou a versão atual do aviso de privacidade (H3).
     */
    public function aceitouAvisoPrivacidade(): bool
    {
        return $this->privacy_notice_accepted_at !== null
            && $this->privacy_notice_version === TextoVersionado::avisoPrivacidade()->versao;
    }
}
