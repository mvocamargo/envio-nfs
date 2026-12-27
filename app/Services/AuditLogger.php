<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditLogger
{
    public function __construct(
        private readonly AuthFactory $auth,
    ) {}

    /**
     * Grava um registro de auditoria.
     *
     * Quando `$actor` não é informado, usa o usuário autenticado (se houver).
     *
     * @param  array<string, mixed>  $metadata
     */
    public function log(string $action, ?Model $subject = null, array $metadata = [], ?Model $actor = null): AuditLog
    {
        $actor ??= $this->currentActor();
        $request = request();

        return AuditLog::query()->create([
            'action' => $action,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => $this->userAgent($request),
        ]);
    }

    private function currentActor(): ?Model
    {
        $user = $this->auth->guard()->user();

        return $user instanceof Model ? $user : null;
    }

    private function userAgent(Request $request): ?string
    {
        $userAgent = $request->userAgent();

        return $userAgent === null ? null : Str::limit($userAgent, 509);
    }
}
