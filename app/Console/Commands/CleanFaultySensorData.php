<?php

namespace App\Console\Commands;

use App\Models\AiAnalysis;
use App\Models\SensorData;
use App\Services\PondAnalysisService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Bersihkan bacaan lama yang tidak logik (disimpan sebelum semakan baharu wujud):
 * nilai rosak jadi NULL dan keputusan AI yang dikira daripadanya dipadam.
 * Salinan sandaran CSV disimpan dahulu dalam storage/app/backups.
 */
class CleanFaultySensorData extends Command
{
    protected $signature = 'sensors:clean-faulty {--dry-run : Only count, change nothing}';
    protected $description = 'Set impossible sensor values to NULL and remove AI results computed from them';

    public function handle(PondAnalysisService $analysis): int
    {
        $cols = ['temperature', 'ph_level', 'turbidity'];
        $bad = [];

        SensorData::orderBy('data_id')->chunk(1000, function ($rows) use ($analysis, $cols, &$bad) {
            foreach ($rows as $row) {
                $values = array_filter($row->only($cols), fn ($v) => $v !== null);
                $invalid = array_values(array_intersect($analysis->invalidParameters($values), array_keys($values)));
                if ($invalid) {
                    $bad[$row->data_id] = ['row' => $row, 'invalid' => $invalid];
                }
            }
        });

        $aiRows = AiAnalysis::whereIn('data_id', array_keys($bad))->get();
        $perCol = array_count_values(array_merge(...array_column($bad, 'invalid') ?: [[]]));
        $this->info(count($bad) . ' readings with impossible values ' . json_encode($perCol) . ', ' . $aiRows->count() . ' AI results computed from them.');

        if (! $bad || $this->option('dry-run')) {
            return self::SUCCESS;
        }

        // Sandaran dahulu supaya boleh dipulihkan
        $file = 'backups/faulty_sensor_data_' . now()->format('Ymd_His') . '.csv';
        $csv = "table,id,data_id,device_id,temperature,ph_level,turbidity,timestamp,risk_status,estimated_weight,days_in_culture,created_at\n";
        foreach ($bad as $b) {
            $r = $b['row'];
            $csv .= "sensor_data,{$r->data_id},{$r->data_id},{$r->device_id},{$r->temperature},{$r->ph_level},{$r->turbidity},{$r->timestamp},,,,\n";
        }
        foreach ($aiRows as $a) {
            $csv .= "ai_analysis,{$a->analysis_id},{$a->data_id},,,,,,{$a->risk_status},{$a->estimated_weight},{$a->days_in_culture},{$a->created_at}\n";
        }
        Storage::put($file, $csv);
        $this->info('Backup: ' . storage_path("app/{$file}"));

        DB::transaction(function () use ($bad, $aiRows) {
            foreach ($bad as $id => $b) {
                SensorData::whereKey($id)->update(array_fill_keys($b['invalid'], null));
            }
            AiAnalysis::whereKey($aiRows->modelKeys())->delete();
        });

        $this->info('Done: impossible values set to NULL, ' . $aiRows->count() . ' AI results removed.');

        return self::SUCCESS;
    }
}
