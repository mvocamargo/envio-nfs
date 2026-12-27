<?php

namespace App\Filament\Pages\Auth;

use App\Facades\Audit;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login do painel.
 *
 * - Limite de 5 tentativas de senha erradas por minuto por e-mail + IP (troca o
 *   limite padrão do Filament, que é só por IP e conta também os acertos).
 * - Sem "lembrar de mim" e sem "esqueci a senha": a senha é redefinida por outro admin.
 * - O desafio de MFA tem o limite próprio do Filament (por usuário).
 */
class Login extends BaseLogin
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        if ($this->isSubmittingMultiFactorChallenge()) {
            return parent::authenticate();
        }

        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            event(new Lockout(request()));

            Audit::log('admin.login_throttled', null, ['email' => Str::limit($this->email(), 255)]);

            $this->getRateLimitedNotification(new TooManyRequestsException(
                static::class,
                'authenticate',
                (string) request()->ip(),
                RateLimiter::availableIn($key),
            ))?->send();

            return null;
        }

        try {
            $response = parent::authenticate();
        } catch (ValidationException $exception) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            throw $exception;
        }

        // Senha correta (login concluído ou desafio de MFA aberto).
        RateLimiter::clear($key);

        return $response;
    }

    /**
     * O limite por IP do Filament fica desligado; o controle é o de {@see throttleKey()}.
     */
    protected function rateLimit(mixed $maxAttempts, mixed $decaySeconds = 60, mixed $method = null, mixed $component = null): void {}

    protected function throttleKey(): string
    {
        return 'admin-login:'.hash('sha256', $this->email().'|'.request()->ip());
    }

    private function email(): string
    {
        $email = data_get($this->data, 'email');

        return is_string($email) ? Str::lower(trim($email)) : '';
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
            ]);
    }
}
