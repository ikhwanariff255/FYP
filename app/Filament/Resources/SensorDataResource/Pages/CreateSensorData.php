<?php

namespace App\Filament\Resources\SensorDataResource\Pages;

use App\Filament\Resources\SensorDataResource;
use App\Models\PondDevice;
use App\Services\SensorIngestService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CreateSensorData extends CreateRecord
{
    protected static string $resource = SensorDataResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $device = PondDevice::findOrFail($data['device_id']);
        $at = Carbon::parse($data['timestamp'] ?? now());

        // Bacaan manual tidak mencetuskan notifikasi kepada penternak
        $r = app(SensorIngestService::class)->ingest($device, $data, $at, alerts: false);

        if ($r['ai']) {
            Notification::make()->success()
                ->title("AI: {$r['ai']->risk_status}, {$r['ai']->estimated_weight} g")
                ->send();
        } elseif ($r['ai_error']) {
            Notification::make()->warning()->title('AI not run')->body($r['ai_error'])->send();
        }

        return $r['sensor'];
    }
}
