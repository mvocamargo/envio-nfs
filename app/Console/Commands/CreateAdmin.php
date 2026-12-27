<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Services\AdminAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Cria um admin do painel. A senha é sempre pedida de forma interativa (nunca por
 * argumento, para não ir para o histórico do shell). O MFA é configurado pelo próprio
 * admin no primeiro login.
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create
                            {--name= : Nome do admin}
                            {--email= : E-mail do admin (login)}';

    protected $description = 'Cria um administrador do painel (/admin)';

    public function handle(AdminAccounts $accounts): int
    {
        $name = $this->option('name') ?: text(
            label: 'Nome',
            required: true,
            validate: fn (string $value): ?string => $this->firstError('name', $value, ['required', 'string', 'max:255']),
        );

        $email = $this->option('email') ?: text(
            label: 'E-mail',
            required: true,
            validate: fn (string $value): ?string => $this->firstError('email', $value, $this->emailRules()),
        );

        $email = Str::lower(trim((string) $email));

        $errors = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:255'], 'email' => $this->emailRules()],
        )->errors();

        if ($errors->isNotEmpty()) {
            foreach ($errors->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $password = password(
            label: 'Senha',
            required: true,
            validate: fn (string $value): ?string => $this->firstError('password', $value, ['required', Password::defaults()]),
            hint: 'Mínimo de 12 caracteres, com letras maiúsculas e minúsculas, números e símbolos.',
        );

        $confirmation = password(label: 'Confirme a senha', required: true);

        if (! hash_equals($password, $confirmation)) {
            $this->components->error('As senhas não conferem.');

            return self::FAILURE;
        }

        $admin = $accounts->create((string) $name, $email, $password);

        $this->components->info("Admin #{$admin->id} ({$admin->email}) criado. O MFA será configurado no primeiro login em ".url('/admin').'.');

        return self::SUCCESS;
    }

    /**
     * @return list<mixed>
     */
    private function emailRules(): array
    {
        return ['required', 'string', 'email', 'max:255', Rule::unique(Admin::class, 'email')];
    }

    /**
     * @param  list<mixed>  $rules
     */
    private function firstError(string $field, string $value, array $rules): ?string
    {
        $field === 'email' && $value = Str::lower(trim($value));

        return Validator::make([$field => $value], [$field => $rules])->errors()->first($field) ?: null;
    }
}
