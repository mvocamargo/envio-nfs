<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Valida no servidor o usuário devolvido pelo Google (A3) e localiza ou cria
 * o fornecedor pelo `google_id` (A2).
 */
class GoogleLogin
{
    /**
     * @throws LoginRecusado quando qualquer verificação falha; nenhum usuário é criado.
     */
    public function autenticar(SocialiteUser $googleUser): User
    {
        $this->validar($googleUser);

        $email = Str::lower((string) $googleUser->getEmail());

        return DB::transaction(function () use ($googleUser, $email): User {
            $user = User::query()->where('google_id', $googleUser->getId())->lockForUpdate()->first();

            $emailEmUso = User::query()
                ->where('email', $email)
                ->when($user, fn ($query) => $query->whereKeyNot($user->getKey()))
                ->exists();

            if ($emailEmUso) {
                throw new LoginRecusado(LoginRecusado::EMAIL_EM_USO, $email, $this->hd($googleUser));
            }

            $user ??= new User(['google_id' => (string) $googleUser->getId()]);

            $user->fill([
                'name' => $googleUser->getName() ?: $email,
                'email' => $email,
                'avatar' => $googleUser->getAvatar(),
                'last_login_at' => now(),
            ]);
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        });
    }

    private function validar(SocialiteUser $googleUser): void
    {
        $dominio = Str::lower((string) config('faturamento.dominio_permitido'));
        $hd = $this->hd($googleUser);
        $email = $googleUser->getEmail() === null ? null : Str::lower($googleUser->getEmail());

        if ($hd === null || $hd === '') {
            throw new LoginRecusado(LoginRecusado::HD_AUSENTE, $email, $hd);
        }

        if (Str::lower($hd) !== $dominio) {
            throw new LoginRecusado(LoginRecusado::HD_INVALIDO, $email, $hd);
        }

        if (! $this->emailVerificado($googleUser)) {
            throw new LoginRecusado(LoginRecusado::EMAIL_NAO_VERIFICADO, $email, $hd);
        }

        if ($email === null || Str::afterLast($email, '@') !== $dominio || substr_count($email, '@') !== 1) {
            throw new LoginRecusado(LoginRecusado::EMAIL_FORA_DO_DOMINIO, $email, $hd);
        }

        if (blank($googleUser->getId())) {
            throw new LoginRecusado(LoginRecusado::FALHA_OAUTH, $email, $hd);
        }
    }

    private function hd(SocialiteUser $googleUser): ?string
    {
        $hd = $this->raw($googleUser)['hd'] ?? null;

        return is_string($hd) ? $hd : null;
    }

    private function emailVerificado(SocialiteUser $googleUser): bool
    {
        $verificado = $this->raw($googleUser)['email_verified'] ?? null;

        return $verificado === true || $verificado === 'true';
    }

    /**
     * @return array<string, mixed>
     */
    private function raw(SocialiteUser $googleUser): array
    {
        return method_exists($googleUser, 'getRaw') ? (array) $googleUser->getRaw() : [];
    }
}
