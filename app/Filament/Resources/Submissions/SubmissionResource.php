<?php

namespace App\Filament\Resources\Submissions;

use App\Filament\Resources\Submissions\Pages\ListSubmissions;
use App\Filament\Resources\Submissions\Pages\ViewSubmission;
use App\Filament\Resources\Submissions\RelationManagers\ArquivosRelationManager;
use App\Filament\Resources\Submissions\Schemas\SubmissionInfolist;
use App\Filament\Resources\Submissions\Tables\SubmissionsTable;
use App\Models\Admin;
use App\Models\Submission;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Envios de faturamento no painel (T5c): somente leitura. As únicas ações
 * que alteram algo são o soft delete (e a restauração) e o reenvio do e-mail
 * de confirmação (T5c.1), todas auditadas.
 *
 * Os modelos Submission* são da T3. A SubmissionPolicy é do fornecedor
 * (`User`); no painel a autorização é decidida aqui: todo admin autenticado
 * com MFA vê, ninguém cria nem edita, e não existe exclusão física.
 */
class SubmissionResource extends Resource
{
    protected static ?string $model = Submission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'envio';

    protected static ?string $pluralModelLabel = 'envios';

    protected static ?string $navigationLabel = 'Envios';

    protected static ?string $recordTitleAttribute = 'protocol';

    protected static ?int $navigationSort = 0;

    /** Ações permitidas no painel; qualquer outra é negada. */
    private const ACOES_PERMITIDAS = ['viewAny', 'view', 'delete', 'restore', 'reenviarEmail'];

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $acao = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);

        if (! in_array($acao, self::ACOES_PERMITIDAS, true)) {
            return Response::deny();
        }

        if ($record instanceof Submission) {
            return match ($acao) {
                'delete' => $record->trashed() ? Response::deny() : Response::allow(),
                'restore' => $record->trashed() ? Response::allow() : Response::deny(),
                'reenviarEmail' => $record->trashed() ? Response::deny('Envio excluído não reenvia e-mail.') : Response::allow(),
                default => Response::allow(),
            };
        }

        return Response::allow();
    }

    /**
     * Reenvio do e-mail: só admin ativo do painel e só para envio não excluído.
     */
    public static function podeReenviarEmail(Submission $envio): bool
    {
        $admin = Filament::auth()->user();

        return $admin instanceof Admin
            && $admin->active
            && static::getAuthorizationResponse('reenviarEmail', $envio)->allowed();
    }

    /**
     * @return Builder<Submission>
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        // O detalhe abre também envios excluídos (para consulta e restauração).
        return Submission::query()->withTrashed();
    }

    public static function infolist(Schema $schema): Schema
    {
        return SubmissionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SubmissionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ArquivosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubmissions::route('/'),
            'view' => ViewSubmission::route('/{record}'),
        ];
    }
}
