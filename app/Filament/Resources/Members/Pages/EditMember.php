<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberResource;
use App\Models\User;
use App\Services\Membership;
use App\Support\Phone;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditMember extends EditRecord
{
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->hidden(fn (User $record): bool => $record->isOnlyAdmin()),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();

        $data['firstname'] = $user->firstName();
        $data['phone'] = Phone::pretty($user->phone);
        $data['lastname'] = $user->lastName();

        foreach (Membership::DETAILS as $key) {
            $data[$key] = $user->meta($key);
        }

        $data['privileges'] = array_values(array_filter(
            array_keys(User::PRIVILEGES),
            fn (string $privilege) => $user->meta('allow.'.$privilege) === 'true',
        ));

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $user */
        $user = $this->getRecord();

        if ($data['status'] !== 'admin' && $user->isOnlyAdmin()) {
            throw ValidationException::withMessages([
                'data.status' => 'This is the only admin. Make another member an admin first.',
            ]);
        }

        return MemberResource::mapFormData($data, (int) $user->getKey());
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->getRecord();

        MemberResource::saveMeta($user, $this->form->getRawState());
    }
}
