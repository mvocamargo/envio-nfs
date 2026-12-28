<?php

namespace App\Filament\Resources\Submissions\RelationManagers;

use App\Filament\Resources\Submissions\Tables\SubmissionsTable;
use App\Models\SubmissionFile;
use App\Services\Envios\DownloadDeArquivo;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * PDFs do envio. O download gera uma URL assinada de 5 minutos e um
 * registro de auditoria (A8); nada aqui altera o envio.
 */
class ArquivosRelationManager extends RelationManager
{
    protected static string $relationship = 'files';

    protected static ?string $title = 'Arquivos';

    protected static ?string $modelLabel = 'arquivo';

    protected static ?string $pluralModelLabel = 'arquivos';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('invoice'))
            ->defaultSort(fn (Builder $query) => $query->orderBy('submission_invoice_id')->orderBy('position'))
            ->paginated(false)
            ->columns([
                TextColumn::make('invoice.number')->label('NF'),
                TextColumn::make('original_name')->label('Arquivo')->wrap(),
                TextColumn::make('size')
                    ->label('Tamanho')
                    ->formatStateUsing(fn (SubmissionFile $record): string => $record->tamanhoFormatado()),
                TextColumn::make('sha256')
                    ->label('SHA-256')
                    ->limit(12)
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->headerActions([])
            ->recordActions([
                Action::make('baixar')
                    ->label('Baixar')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->authorize(fn (): bool => SubmissionsTable::admin() !== null)
                    ->action(function (SubmissionFile $record, DownloadDeArquivo $download): void {
                        $admin = SubmissionsTable::admin();
                        abort_if($admin === null, 403);

                        $this->redirect($download->url($record, $admin));
                    }),
            ])
            ->toolbarActions([]);
    }
}
