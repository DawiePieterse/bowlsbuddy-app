<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Models\Booking;
use Filament\Resources\Pages\CreateRecord;

class CreateBooking extends CreateRecord
{
    protected static string $resource = BookingResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function beforeValidate(): void
    {
        BookingResource::lockRink($this->form->getRawState());
    }

    protected function beforeCreate(): void
    {
        BookingResource::check($this->form->getRawState());
    }

    /** @param  array<string, mixed>  $data */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return BookingResource::bookingColumns($data);
    }

    protected function afterCreate(): void
    {
        /** @var Booking $booking */
        $booking = $this->getRecord();

        BookingResource::saveReservationAndMeta($booking, $this->form->getRawState());
    }
}
