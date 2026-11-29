<?php

namespace App\Services;

use App\Models\AiAnalysis;
use App\Models\PondDevice;
use App\Models\SensorData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

/**
 * Satu laluan untuk setiap bacaan sensor baharu (MQTT, API /api/sensor/store dan borang admin):
 *  1. Tolak nilai yang tidak logik (lajur itu disimpan sebagai NULL, bukan nilai rosak)
 *  2. Simpan bacaan
 *  3. Jalankan model Random Forest (predict.py) hanya jika ketiga-tiga nilai sah
 *  4. Nilai amaran kepada penternak
 */
class SensorIngestService
{
    public function __construct(protected PondAnalysisService $analysis)
    {
    }

    /**
     * @return array{sensor: ?SensorData, rejected: array<string,string>, ai: ?AiAnalysis, ai_error: ?string, confidence: ?float}
     */
    public function ingest(PondDevice $device, array $reading, ?Carbon $at = null, bool $alerts = true): array
    {
        $at ??= now();
        $clean = $this->analysis->cleanReading($device, $reading, $at);
        $values = $clean['values'];
        $rejected = $clean['rejected'];

        // Simpan nilai mentah yang ditolak (bukan dalam jadual) supaya mesej "sensor fault" boleh tunjuk apa yang dihantar
        if ($rejected) {
            $raw = [];
            foreach (array_keys($rejected) as $col) {
                $raw[$col] = isset($reading[$col]) && is_numeric($reading[$col]) ? (float) $reading[$col] : null;
            }
            Cache::put(self::rejectedKey($device), array_filter($raw, fn ($v) => $v !== null), now()->addDay());
        } else {
            Cache::forget(self::rejectedKey($device));
        }

        // Bacaan tetap disimpan walaupun semua nilai rosak (semuanya NULL): ini tanda peranti masih
        // dalam talian, dan sistem boleh beri amaran "sensor fault" dan bukan "offline"
        $sensor = SensorData::create([
            'device_id'   => $device->device_id,
            'temperature' => $values['temperature'],
            'ph_level'    => $values['ph_level'],
            'turbidity'   => $values['turbidity'],
            'timestamp'   => $at,
        ]);

        $result = ['sensor' => $sensor, 'rejected' => $rejected, 'ai' => null, 'ai_error' => null, 'confidence' => null];

        if ($rejected) {
            $result['ai_error'] = 'skipped: faulty ' . implode(', ', array_keys($rejected));
        } else {
            $result = array_merge($result, $this->runAi($device, $sensor, $values, $at));
        }

        if ($alerts) {
            try {
                app(PondAlertService::class)->evaluate($device);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $result;
    }

    /** Jalankan predict.py dan simpan keputusan. Tiada keputusan palsu disimpan jika AI gagal. */
    protected function runAi(PondDevice $device, SensorData $sensor, array $values, Carbon $at): array
    {
        $features = $this->analysis->mlFeatures($device, $values, $at);

        $process = new Process([config('aquaculture.python_bin', 'python3'), base_path('predict.py'), '--json', json_encode($features)]);
        $process->setTimeout(30);
        $process->run();

        $line = collect(explode("\n", trim($process->getOutput())))->first(fn ($l) => str_contains($l, '|'));
        $parts = $line ? explode('|', trim($line)) : [];

        if (! $process->isSuccessful() || empty($parts[0]) || $parts[0] === 'Error' || ! isset($parts[1])) {
            return ['ai_error' => trim($process->getErrorOutput() ?: ($line ?? 'no output from predict.py'))];
        }

        $ai = AiAnalysis::create([
            'data_id'          => $sensor->getKey(),
            'risk_status'      => trim($parts[0]),
            'estimated_weight' => (float) $parts[1],
            'days_in_culture'  => $features['growth']['days_in_culture'],
            'created_at'       => $at,
            'updated_at'       => $at,
        ]);

        return ['ai' => $ai, 'confidence' => isset($parts[2]) ? (float) $parts[2] : null];
    }

    /** Nilai mentah terakhir yang ditolak bagi peranti ini, cth. ['turbidity' => 3000.0]. */
    public static function lastRejected(PondDevice $device): array
    {
        return Cache::get(self::rejectedKey($device), []);
    }

    protected static function rejectedKey(PondDevice $device): string
    {
        return "sensor-rejected-{$device->device_id}";
    }
}
