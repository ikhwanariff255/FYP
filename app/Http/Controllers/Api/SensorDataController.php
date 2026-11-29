<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PondDevice;
use App\Services\SensorIngestService;
use Illuminate\Http\Request;

class SensorDataController extends Controller
{
    /** POST /api/sensor/store: laluan HTTP alternatif kepada MQTT (cth. ujian dengan Postman). */
    public function store(Request $request, SensorIngestService $ingest)
    {
        $request->validate([
            'mac_address' => 'required|string',
            'temperature' => 'required|numeric',
            'ph_level'    => 'required|numeric',
            'turbidity'   => 'required|numeric',
        ]);

        $device = PondDevice::where('mac_address', $request->mac_address)->first();
        if (! $device) {
            return response()->json(['error' => 'Device (MAC Address) tidak dijumpai dalam pangkalan data'], 404);
        }

        // Nilai tidak logik disimpan sebagai NULL dan AI tidak dijalankan
        $r = $ingest->ingest($device, $request->only(['temperature', 'ph_level', 'turbidity']));

        return response()->json([
            'status'   => $r['rejected'] ? 'partial' : 'success',
            'data_id'  => $r['sensor']->getKey(),
            'rejected' => $r['rejected'],
            'ai_result' => $r['ai'] ? [
                'risk_status'      => $r['ai']->risk_status,
                'estimated_weight' => $r['ai']->estimated_weight,
                'confidence'       => $r['confidence'],
            ] : null,
            'ai_error' => $r['ai_error'],
        ], 201);
    }
}
