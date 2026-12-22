<?php

namespace App\Filament\Resources\Rinks;

use App\Filament\Resources\Rinks\Pages\EditRink;
use App\Filament\Resources\Rinks\Pages\ListRinks;
use App\Models\Rink;
use App\Services\BookingRules;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Rink settings (PLAN.md section 7). The seconds columns are edited as minutes, hours or days;
 * toForm() and toColumns() convert them. Rinks are configured, not created or deleted, from the panel.
 */
class RinkResource extends Resource
{
    private const STATUSES = [
        'enabled' => 'Open for booking',
        'readonly' => 'Visible, not bookable',
        'disabled' => 'Hidden',
    ];

    /** 00:00 to 23:59, with or without seconds, or 24:00 for a rink that stays open until midnight. */
    private const TIME = '/^(([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?|24:00(:00)?)$/';

    protected static ?string $model = Rink::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Rink')->schema([
                TextInput::make('name')->required()->maxLength(32)
                    ->helperText('The part before the dash is the green: A-1 is on green A.'),
                Select::make('status')->options(self::STATUSES)->required(),
                TextInput::make('capacity')->numeric()->minValue(1)->maxValue(8)->required()
                    ->label('Players per rink'),
                TextInput::make('priority')->numeric()->required()
                    ->helperText('Sort order on the calendar.'),
            ])->columns(2),

            Section::make('Times')->schema([
                ...self::timeFields(),
            ])->columns(2),
        ]);
    }

    /** @return list<TextInput> the times, for one rink's page and for changing several rinks at once */
    private static function timeFields(): array
    {
        return [
            TextInput::make('time_start')->label('First slot starts')->placeholder('12:00')->required()
                ->regex(self::TIME)->validationMessages(['regex' => 'Give a time like 12:00.']),
            TextInput::make('time_end')->label('Last slot ends')->placeholder('17:00')->required()
                ->regex(self::TIME)->validationMessages(['regex' => 'Give a time like 17:00.'])
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                    if (BookingRules::seconds((string) $value) <= BookingRules::seconds((string) $get('time_start'))) {
                        $fail('The last slot must end after the first one starts.');
                    }
                }),
            TextInput::make('slot_minutes')->label('Slot length (minutes)')->numeric()->minValue(15)->maxValue(240)->required(),
            TextInput::make('booking_range_days')->label('Bookable ahead (days)')->numeric()->minValue(1)->maxValue(60)->required(),
            TextInput::make('cancel_range_hours')->label('Cancel cut-off (hours)')->numeric()->minValue(0)->maxValue(168)->required()
                ->helperText('0 lets members cancel right up to the start of the slot.'),
        ];
    }

    /**
     * The seconds columns as the form's minutes, days and hours.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toForm(array $data): array
    {
        $data['time_start'] = substr((string) $data['time_start'], 0, 5);
        $data['time_end'] = substr((string) $data['time_end'], 0, 5);
        $data['slot_minutes'] = (int) (($data['time_block'] ?? 3600) / 60);
        $data['booking_range_days'] = (int) round(($data['range_book'] ?? 0) / 86400);
        $data['cancel_range_hours'] = (int) round(($data['range_cancel'] ?? 0) / 3600);

        return $data;
    }

    /**
     * The form's minutes, days and hours as the seconds columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toColumns(array $data): array
    {
        $slot = ((int) $data['slot_minutes']) * 60;

        $data['time_block'] = $slot;
        $data['time_block_bookable'] = $slot;
        $data['time_block_bookable_max'] = $slot;
        $data['range_book'] = ((int) $data['booking_range_days']) * 86400;
        $data['range_cancel'] = ((int) $data['cancel_range_hours']) * 3600;

        unset($data['slot_minutes'], $data['booking_range_days'], $data['cancel_range_hours']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'enabled' => 'success',
                        'readonly' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('capacity')->label('Players'),
                TextColumn::make('time_start')->label('From')->formatStateUsing(fn (string $state) => substr($state, 0, 5)),
                TextColumn::make('time_end')->label('To')->formatStateUsing(fn (string $state) => substr($state, 0, 5)),
                TextColumn::make('time_block')->label('Slot')->formatStateUsing(fn (int $state) => ($state / 60).' min'),
            ])
            ->defaultSort('priority')
            ->recordActions([
                    EditAction::make(),
            ])
            // All rinks of a club fit on one page, so "select all" really is all of them.
            ->defaultPaginationPageOption(50)
            ->toolbarActions([
                    BulkAction::make('times')
                        ->label('Change playing times')
                        ->icon(Heroicon::OutlinedClock)
                        ->modalDescription('Applies to all the ticked rinks. Bookings already made stay as they are.')
                        ->fillForm(fn (Collection $records): array => self::toForm($records->firstOrFail()->attributesToArray()))
                        ->schema(self::timeFields())
                        ->action(function (Collection $records, array $data): void {
                            DB::transaction(fn () => $records->each(fn (Model $rink) => $rink->update(self::toColumns($data))));
                        })
                        ->successNotificationTitle('Playing times changed')
                        ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRinks::route('/'),
            'edit' => EditRink::route('/{record}/edit'),
        ];
    }
}
