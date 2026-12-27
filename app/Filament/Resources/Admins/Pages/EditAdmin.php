<?php

namespace App\Filament\Resources\Admins\Pages;

use App\Facades\Audit;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Admins\Tables\AdminsTable;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EditAdmin extends EditRecord
{
    protected static string $resource = AdminResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AdminsTable::resetPasswordAction(),
            AdminsTable::resetMfaAction(),
            AdminsTable::deactivateAction(),
            AdminsTable::reactivateAction(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if (isset($data['email'])) {
            $data['email'] = Str::lower((string) $data['email']);
        }

        $actor = auth('admin')->user();

        return DB::transaction(function () use ($record, $data, $actor): Model {
            $record->fill($data);
            $changes = array_keys($record->getDirty());
            $record->save();

            if ($changes !== []) {
                Audit::log('admin.updated', $record, ['fields' => $changes], $actor);
            }

            return $record;
        });
    }
}
