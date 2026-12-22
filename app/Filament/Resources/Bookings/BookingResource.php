<?php

namespace App\Filament\Resources\Bookings;

use App\Filament\Resources\Bookings\Pages\CreateBooking;
use App\Filament\Resources\Bookings\Pages\EditBooking;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Models\Booking;
use App\Models\Reservation;
use App\Models\Rink;
use App\Services\BookingRefusal;
use App\Services\BookingRules;
use App\Support\Settings;
use App\Support\WhatsApp;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * The Secretary's booking management (PLAN.md section 7): list, create for a member, edit,
 * cancel, delete. The date and times live in the booking's reservation; the Create/Edit pages
 * move them in and out of the form.
 */
class BookingResource extends Resource
{
    protected static ?string $model = Booking::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Booking')->schema([
                Select::make('uid')
                    ->label('Member')
                    ->relationship('user', 'alias')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('sid')
                    ->label('Rink')
                    ->options(Rink::query()->orderBy('priority')->pluck('name', 'sid'))
                    ->required(),
                DatePicker::make('date')->required()->native(false)->displayFormat('D j M Y'),
                TimePicker::make('time_start')->label('From')->native(false)->seconds(false)->displayFormat('H:i')->required(),
                TimePicker::make('time_end')->label('To')->native(false)->seconds(false)->displayFormat('H:i')->required()->after('time_start'),
                Select::make('quantity')->label('Players')->options([1 => '1', 2 => '2'])->default(1)->required(),
                Select::make('status')->options(['single' => 'Booked', 'cancelled' => 'Cancelled'])
                    ->default('single')->required(),
            ])->columns(2),

            Section::make('Details')->schema([
                TagsInput::make('player_names')
                    ->label('Other players')
                    ->placeholder('Full first and last names'),
                Textarea::make('notes')->rows(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user.metaEntries', 'rink', 'reservations']))
            ->columns([
                TextColumn::make('firstReservation')
                    ->label('When')
                    ->state(function (Booking $record): string {
                        $reservation = $record->reservations->first();

                        if (! $reservation) {
                            return '-';
                        }

                        return $reservation->date->format('D j M Y').', '
                            .substr($reservation->time_start, 0, 5).'-'.substr($reservation->time_end, 0, 5);
                    }),
                TextColumn::make('rink.name')->label('Rink')->sortable(),
                TextColumn::make('user.alias')->label('Member')->searchable()->sortable(),
                TextColumn::make('quantity')->label('Players'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'cancelled' ? 'Cancelled' : 'Booked')
                    ->color(fn (string $state): string => $state === 'cancelled' ? 'gray' : 'success'),
            ])
            // Games to come soonest first, past and cancelled ones latest first.
            ->defaultSort(fn (Builder $query, $livewire): Builder => self::byStart($query, $livewire instanceof ListBookings && $livewire->activeTab === 'upcoming' ? 'asc' : 'desc'))
            ->filters([
                Filter::make('date')
                    ->schema([DatePicker::make('date')->label('Day')->native(false)->displayFormat('D j M Y')])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['date'] ?? null)
                        ? $query->whereHas('reservations', fn (Builder $slots) => $slots->where('date', substr((string) $data['date'], 0, 10)))
                        : $query)
                    ->indicateUsing(fn (array $data): ?string => filled($data['date'] ?? null)
                        ? CarbonImmutable::parse($data['date'])->format('D j M Y')
                        : null),
                SelectFilter::make('sid')->label('Rink')
                    ->options(Rink::query()->orderBy('priority')->pluck('name', 'sid')),
            ])
            ->recordActions([
                Action::make('cancel')
                    ->visible(fn (Booking $record): bool => $record->status === 'single')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->action(function (Booking $record): void {
                        $record->update(['status' => 'cancelled']);
                        self::offerToTellMember($record);
                    })
                    ->successNotificationTitle('Booking cancelled'),
                EditAction::make(),
                self::deleteAction(),
            ])
            ->toolbarActions([]);
    }

    /**
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    private static function byStart(Builder $query, string $direction): Builder
    {
        return $query->orderByStart($direction);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
            'create' => CreateBooking::route('/create'),
            'edit' => EditBooking::route('/{record}/edit'),
        ];
    }

    /**
     * Splits the virtual reservation and meta fields off the booking columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function bookingColumns(array $data): array
    {
        unset($data['date'], $data['time_start'], $data['time_end'], $data['player_names'], $data['notes']);

        $data['visibility'] ??= 'public';

        return $data;
    }

    /** Deletes the booking and, when it was still to be played, offers the message to the member. */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            // The reservation goes with the booking, so it is read first.
            ->before(fn (Booking $record) => $record->loadMissing(['user.metaEntries', 'rink', 'reservations']))
            ->after(function (Booking $record): void {
                if ($record->status !== 'cancelled') {
                    self::offerToTellMember($record);
                }
            });
    }

    /**
     * After the Secretary cancels or deletes a game still to be played: a WhatsApp message to the member, ready
     * to send. The app sends nothing itself.
     */
    public static function offerToTellMember(Booking $booking): void
    {
        $slot = $booking->reservations->first();
        $start = $slot === null ? null : CarbonImmutable::parse($slot->date->format('Y-m-d').' '.$slot->time_start);

        if ($start === null || $start->isPast() || $booking->user === null) {
            return;
        }

        $url = WhatsApp::to($booking->user->phone, sprintf(
            'Hi %s, your booking of rink %s at %s on %s at %s has been cancelled.',
            $booking->user->firstName(),
            $booking->rink?->name,
            app(Settings::class)->clubName(),
            $start->format('D j M'),
            $start->format('H:i'),
        ));

        Notification::make()
            ->title('Let '.$booking->user->fullName().' know')
            ->body($url === null ? 'There is no cellphone number for this member, so please tell them yourself.' : 'The app has not told them.')
            ->warning()
            ->persistent()
            ->actions($url === null ? [] : [
                Action::make('tellMember')->label('Send on WhatsApp')->button()->url($url, shouldOpenInNewTab: true),
            ])
            ->send();
    }

    /**
     * Locks the chosen rink, as BookingService does, so a member booking the same slot at the same moment waits.
     * It must be the first query in the page's transaction, or later checks could read older data.
     *
     * @param  array<string, mixed>  $state  the form's raw state
     */
    public static function lockRink(array $state): void
    {
        Rink::query()->whereKey($state['sid'] ?? null)->lockForUpdate()->first();
    }

    /**
     * Stops a booking where the game can't be played, with the reason at the field to change. Cancelled
     * bookings take no rink, and an existing booking is only checked when its rink, time, players or status
     * change, so its notes can still be edited later.
     *
     * @param  array<string, mixed>  $state  the form's raw state
     */
    public static function check(array $state, ?Booking $editing = null): void
    {
        if ($state['status'] === 'cancelled') {
            return;
        }

        $rink = Rink::query()->findOrFail($state['sid']);
        $date = CarbonImmutable::parse($state['date'])->toDateString();
        $start = CarbonImmutable::parse($date.' '.CarbonImmutable::parse($state['time_start'])->format('H:i'));
        $end = CarbonImmutable::parse($date.' '.CarbonImmutable::parse($state['time_end'])->format('H:i'));
        $players = (int) $state['quantity'];
        $slot = $editing?->reservations()->first();

        if ($editing !== null && $slot !== null && $editing->status !== 'cancelled'
            && (int) $editing->sid === $rink->sid && $editing->quantity === $players
            && $slot->date->toDateString() === $date
            && BookingRules::seconds($slot->time_start) === BookingRules::seconds($start->format('H:i'))
            && BookingRules::seconds($slot->time_end) === BookingRules::seconds($end->format('H:i'))) {
            return;
        }

        $refusal = app(BookingRules::class)->adminRefusal($rink, $start, $end, $players, $editing);

        if ($refusal !== null) {
            $field = match ($refusal) {
                BookingRefusal::InvalidTime, BookingRefusal::OutsidePlayingHours => 'time_start',
                BookingRefusal::DayHidden, BookingRefusal::GreenClosed => 'date',
                BookingRefusal::TooManyPlayers => 'quantity',
                default => 'sid',
            };

            throw ValidationException::withMessages(['data.'.$field => match ($refusal) {
                BookingRefusal::OutsidePlayingHours, BookingRefusal::InvalidTime => sprintf(
                    'Rink %s has slots of %d minutes from %s to %s.',
                    $rink->name, intdiv($rink->time_block, 60), substr($rink->time_start, 0, 5), substr($rink->time_end, 0, 5),
                ),
                BookingRefusal::Occupied => 'Rink '.$rink->name.' is already booked at this time.',
                default => $refusal->message(),
            }]);
        }
    }

    /** @param  array<string, mixed>  $state  the form's raw state */
    public static function saveReservationAndMeta(Booking $booking, array $state): void
    {
        $values = [
            'date' => $state['date'],
            'time_start' => $state['time_start'],
            'time_end' => $state['time_end'],
        ];

        $reservation = $booking->reservations()->first();

        if ($reservation instanceof Reservation) {
            $reservation->update($values);
        } else {
            $booking->reservations()->create($values);
        }

        $booking->setPlayerNames(array_map(strval(...), (array) ($state['player_names'] ?? [])));
        $booking->setMeta('notes', trim((string) ($state['notes'] ?? '')) ?: null);
    }
}
