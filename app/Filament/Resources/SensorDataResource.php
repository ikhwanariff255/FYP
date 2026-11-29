<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SensorDataResource\Pages;
use App\Models\SensorData;
use Filament\Forms;
use Filament\Forms\Form;
use App\Filament\Concerns\AdminOnlyResource;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Enums\FiltersLayout;

class SensorDataResource extends Resource
{
    use AdminOnlyResource;

    protected static ?string $model = SensorData::class;

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';
    protected static ?string $navigationGroup = 'Data & AI';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'Sensor Data';
    protected static ?string $pluralModelLabel = 'Sensor Data';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('device_id')
                    ->relationship('device', 'pond_name')
                    ->required()
                    ->label('Pond Device'),
                Forms\Components\TextInput::make('temperature')
                    ->required(fn (string $operation) => $operation === 'create')
                    ->numeric()
                    ->minValue(config('aquaculture.plausible.temperature.0'))
                    ->maxValue(config('aquaculture.plausible.temperature.1'))
                    ->notIn(config('aquaculture.sensor_fault_values.temperature', []))
                    ->validationMessages(['not_in' => 'This is a sensor fault value, not a real reading.'])
                    ->helperText('Allowed: ' . implode(' – ', config('aquaculture.plausible.temperature')))
                    ->label('Temperature (°C)'),
                Forms\Components\TextInput::make('ph_level')
                    ->required(fn (string $operation) => $operation === 'create')
                    ->numeric()
                    ->minValue(config('aquaculture.plausible.ph_level.0'))
                    ->maxValue(config('aquaculture.plausible.ph_level.1'))
                    ->notIn(config('aquaculture.sensor_fault_values.ph_level', []))
                    ->validationMessages(['not_in' => 'This is a sensor fault value, not a real reading.'])
                    ->helperText('Allowed: ' . implode(' – ', config('aquaculture.plausible.ph_level')))
                    ->label('pH Level'),
                Forms\Components\TextInput::make('turbidity')
                    ->required(fn (string $operation) => $operation === 'create')
                    ->numeric()
                    ->minValue(config('aquaculture.plausible.turbidity.0'))
                    ->maxValue(config('aquaculture.plausible.turbidity.1'))
                    ->notIn(config('aquaculture.sensor_fault_values.turbidity', []))
                    ->validationMessages(['not_in' => 'This is a sensor fault value, not a real reading.'])
                    ->helperText('Allowed: ' . implode(' – ', config('aquaculture.plausible.turbidity')))
                    ->label('Turbidity (NTU)'),
                Forms\Components\DateTimePicker::make('timestamp')
                    ->required()
                    ->default(now())
                    ->label('Timestamp'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('data_id')
                    ->sortable()
                    ->label('ID'),
                Tables\Columns\TextColumn::make('device.pond_name')
                    ->searchable()
                    ->sortable()
                    ->label('Pond Name'),
                Tables\Columns\TextColumn::make('temperature')
                    ->placeholder('sensor fault')
                    ->numeric(decimalPlaces: 2)
                    ->sortable()
                    ->label('Temp (°C)'),
                Tables\Columns\TextColumn::make('ph_level')
                    ->placeholder('sensor fault')
                    ->numeric(decimalPlaces: 2)
                    ->sortable()
                    ->label('pH'),
                Tables\Columns\TextColumn::make('turbidity')
                    ->placeholder('sensor fault')
                    ->numeric(decimalPlaces: 2)
                    ->sortable()
                    ->label('Turbidity'),
                Tables\Columns\TextColumn::make('timestamp')
                    ->dateTime()
                    ->sortable()
                    ->label('Recorded At'),
            ])
            ->defaultSort('timestamp', 'desc')
            ->filters([
                SelectFilter::make('device_id')
                    ->relationship('device', 'pond_name')
                    ->label('Pilih Kolam')
                    ->placeholder('Semua Kolam')
                    ->searchable()
                    ->preload(),
            ], layout: FiltersLayout::AboveContent)
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSensorData::route('/'),
            'create' => Pages\CreateSensorData::route('/create'),
            'edit' => Pages\EditSensorData::route('/{record}/edit'),
        ];
    }
}