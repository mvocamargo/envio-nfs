<?php

namespace App\Filament\Resources\Submissions\Pages;

use App\Filament\Resources\Submissions\SubmissionResource;
use App\Filament\Resources\Submissions\Tables\SubmissionsTable;
use Filament\Resources\Pages\ViewRecord;

class ViewSubmission extends ViewRecord
{
    protected static string $resource = SubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SubmissionsTable::reenviarEmail(),
            SubmissionsTable::excluir(),
            SubmissionsTable::restaurar(),
        ];
    }
}
