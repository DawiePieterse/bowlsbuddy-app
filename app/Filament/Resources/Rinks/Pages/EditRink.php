<?php

namespace App\Filament\Resources\Rinks\Pages;

use App\Filament\Pages\AffectedBookings;
use App\Filament\Resources\Rinks\RinkResource;
use Filament\Resources\Pages\EditRecord;

class EditRink extends EditRecord
{
    protected static string $resource = RinkResource::class;

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return RinkResource::toForm($data);
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return RinkResource::toColumns($data);
    }

    /** A rink taken out of use cancels its upcoming bookings, and the Secretary lets the members know. */
    protected function afterSave(): void
    {
        if ($this->getRecord()->wasChanged('status')) {
            AffectedBookings::cancelDisplaced();
        }
    }
}
