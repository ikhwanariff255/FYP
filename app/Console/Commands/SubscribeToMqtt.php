<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use App\Models\PondDevice;
use App\Services\SensorIngestService;

class SubscribeToMqtt extends Command
{
    protected $signature = 'mqtt:subscribe';
    protected $description = 'Subscribe to MQTT topic, save sensor data, and run AI prediction';

    public function handle()
    {
        $config   = config('mqtt-client.connections.default');
        $server   = $config['host'];
        $port     = (int) $config['port'];
        $clientId = 'laravel-subscriber'; // ID tetap diperlukan untuk sesi berterusan (auto-reconnect)

        // Log masuk ke broker dan sambung semula secara automatik jika terputus
        $settings = (new ConnectionSettings)
            ->setUsername($config['auth']['username'])
            ->setPassword($config['auth']['password'])
            ->setConnectTimeout((int) $config['settings']['connect_timeout'])
            ->setKeepAliveInterval((int) $config['settings']['keep_alive_interval'])
            ->setReconnectAutomatically(true)
            ->setMaxReconnectAttempts(10)
            ->setDelayBetweenReconnectAttempts(5000);

        $this->info("Connecting to MQTT Broker at {$server}:{$port}...");

        try {
            $mqtt = new MqttClient($server, $port, $clientId);
            $mqtt->connect($settings, false);

            // Berhenti dengan kemas apabila systemd hantar SIGTERM
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $mqtt->interrupt());
            pcntl_signal(SIGINT, fn () => $mqtt->interrupt());

            $this->info('Listening to MQTT topic: pond/sensor/data...');

            $mqtt->subscribe('pond/sensor/data', function (string $topic, string $message) {
                $this->info("Received message: {$message}");

                $data = json_decode($message, true);

                if ($data && isset($data['mac_address'])) {
                    try {
                        // 1. Cari Peranti berdasarkan MAC Address
                        $device = PondDevice::where('mac_address', $data['mac_address'])->first();

                        if (!$device) {
                            $this->error("Device dengan MAC Address {$data['mac_address']} tidak dijumpai.");
                            return;
                        }

                        // 2. Semak, simpan (nilai tidak logik jadi NULL), jalankan AI dan amaran
                        $r = app(SensorIngestService::class)->ingest($device, $data);
                        $id = $r['sensor']->getKey();

                        if ($r['rejected']) {
                            $why = collect($r['rejected'])->map(fn ($reason, $col) => "{$col}: {$reason}")->implode(', ');
                            $this->warn("Rejected value(s) not saved: {$why}. AI skipped (data_id: {$id})");
                        } elseif ($r['ai']) {
                            $conf = $r['confidence'] !== null ? round($r['confidence'] * 100) . '%' : '-';
                            $this->info("AI: {$r['ai']->risk_status} ({$conf}), {$r['ai']->estimated_weight} g (data_id: {$id})");
                        } else {
                            // Jangan simpan keputusan palsu; panel "AI check" akan tunjuk "Paused"
                            $this->error("AI ERROR: {$r['ai_error']} (data_id: {$id})");
                        }

                    } catch (\Throwable $e) {
                        $this->error("DB/AI ERROR: " . $e->getMessage());
                    }
                }
            }, 0);

            $mqtt->loop(true);
            $mqtt->disconnect();
        } catch (\Exception $e) {
            $this->error('MQTT Connection Error: ' . $e->getMessage());

            // Kod keluar bukan sifar supaya systemd mulakan semula perkhidmatan
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
