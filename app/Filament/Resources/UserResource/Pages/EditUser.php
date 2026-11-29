<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    // Peranan sendiri dikunci dalam borang; pastikan ia tidak berubah walaupun permintaan diubah suai
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record->getKey() === auth()->id()) {
            unset($data['role']);
        }

        return $data;
    }
}
