<?php

namespace App\Facades;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \App\Models\AuditLog log(string $action, ?\Illuminate\Database\Eloquent\Model $subject = null, array<string, mixed> $metadata = [], ?\Illuminate\Database\Eloquent\Model $actor = null)
 *
 * @see AuditLogger
 */
class Audit extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AuditLogger::class;
    }
}
