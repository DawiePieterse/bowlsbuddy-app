<?php

namespace App\Filament\Resources\Bookings\Pages;

use App\Filament\Resources\Bookings\BookingResource;
use App\Models\Booking;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListBookings extends ListRecords
{
    protected static string $resource = BookingResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'upcoming' => Tab::make('Upcoming')
                ->modifyQueryUsing(fn (Builder $query) => $this->live($query, upcoming: true)),
            'past' => Tab::make('Past')
                ->modifyQueryUsing(fn (Builder $query) => $this->live($query, upcoming: false)),
            'cancelled' => Tab::make('Cancelled')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'cancelled')),
        ];
    }

    /**
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private function live(Builder $query, bool $upcoming): Builder
    {
        return $query->where('status', '!=', 'cancelled')->upcoming($upcoming);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
