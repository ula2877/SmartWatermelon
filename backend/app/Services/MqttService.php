<?php

namespace App\Services;

use App\Exceptions\MqttPublishException;
use App\Models\IrrigationSetting;
use App\Models\PumpCommand;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use Throwable;

/**
 * Satu-satunya pintu keluar MQTT aplikasi.
 *
 * Semua publish memakai koneksi singkat per aksi pengguna (bukan per render /
 * bukan per polling dashboard). QoS 1 dan hasil publish diverifikasi dengan
 * menunggu PUBACK dari broker sebelum dianggap berhasil.
 */
class MqttService
{
    public function publishConfig(IrrigationSetting $setting, string $reason = 'config_update'): void
    {
        $this->publish(
            $this->topic('config'),
            $this->configPayload($setting),
            true,
            ['reason' => $reason, 'config_version' => $setting->config_version],
        );
    }

    public function publishCommand(PumpCommand $command): void
    {
        $topic = $this->commandTopic($command);

        $this->publish(
            $topic,
            [
                'command' => $command->source === 'safety' ? 'emergency_stop' : $command->command,
                'command_uid' => $command->command_uid,
                'requested_at' => $command->requested_at?->toIso8601String(),
            ],
            false,
            ['command_uid' => $command->command_uid],
        );
    }

    /**
     * Payload konfigurasi lengkap. Nama field mengikuti kolom database dan
     * firmware (bukan hanya field yang berubah).
     */
    public function configPayload(IrrigationSetting $setting): array
    {
        return [
            'device_uid' => $setting->device?->device_uid,
            'mode' => $setting->mode,
            'threshold_on' => (int) $setting->threshold_on,
            'threshold_off' => (int) $setting->threshold_off,
            'max_pump_duration' => (int) $setting->max_pump_duration,
            'min_irrigation_interval' => (int) $setting->min_irrigation_interval,
            'offline_timeout' => (int) $setting->offline_timeout,
            'sensor_read_interval' => (int) $setting->sensor_read_interval,
            'data_send_interval' => (int) $setting->data_send_interval,
            'dry_adc' => (int) $setting->dry_adc,
            'wet_adc' => (int) $setting->wet_adc,
            'config_version' => (int) $setting->config_version,
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }

    public function topic(string $key): string
    {
        return (string) config("mqtt.topics.{$key}");
    }

    private function commandTopic(PumpCommand $command): string
    {
        if ($command->source === 'safety') {
            return $this->topic('pump_emergency');
        }

        return $command->command === 'on'
            ? $this->topic('pump_on')
            : $this->topic('pump_off');
    }

    private function publish(string $topic, array $payload, bool $retain, array $context = []): void
    {
        if (! config('mqtt.enabled')) {
            throw new MqttPublishException('MQTT dinonaktifkan. Perubahan tidak dapat disinkronkan ke perangkat.');
        }

        $host = (string) config('mqtt.host');
        $port = (int) config('mqtt.port');
        $clientId = config('mqtt.client_id_prefix').'-'.bin2hex(random_bytes(6));
        $timeout = max(1, (int) config('mqtt.publish_timeout', 5));

        $connection = (new ConnectionSettings())
            ->setConnectTimeout(max(1, (int) config('mqtt.connect_timeout', 5)))
            ->setSocketTimeout(max(1, (int) config('mqtt.socket_timeout', 5)))
            ->setKeepAliveInterval(30)
            ->setReconnectAutomatically(false);

        if (config('mqtt.username')) {
            $connection->setUsername((string) config('mqtt.username'));
        }
        if (config('mqtt.password')) {
            $connection->setPassword((string) config('mqtt.password'));
        }
        if (config('mqtt.tls')) {
            $connection->setUseTls(true);
        }

        $client = new class(
            $host,
            $port,
            $clientId,
            MqttClient::MQTT_3_1_1,
            null,
            Log::getLogger(),
        ) extends MqttClient {
            public function queuesAreEmpty(): bool
            {
                return $this->allQueuesAreEmpty();
            }
        };

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        try {
            $client->connect($connection, true);
            $client->publish($topic, $json, MqttClient::QOS_AT_LEAST_ONCE, $retain);

            // Tunggu PUBACK (QoS 1). Tanpa ini, "publish" hanya berarti data
            // sudah ditulis ke socket, bukan sudah diterima broker.
            $client->loop(true, true, $timeout);
            $confirmed = $client->queuesAreEmpty();

            $client->disconnect();

            if (! $confirmed) {
                throw new MqttPublishException("Broker MQTT tidak mengonfirmasi pesan pada topic {$topic}.");
            }

            Log::info('MQTT publish confirmed.', [
                'topic' => $topic,
                'qos' => 1,
                'retain' => $retain,
                'context' => $context,
            ]);
        } catch (MqttPublishException $e) {
            throw $e;
        } catch (Throwable $e) {
            try {
                $client->disconnect();
            } catch (Throwable) {
                // koneksi memang sudah tidak sehat
            }

            Log::error('MQTT publish failed.', [
                'broker' => "{$host}:{$port}",
                'topic' => $topic,
                'retain' => $retain,
                'error' => $e->getMessage(),
                'context' => $context,
            ]);

            throw new MqttPublishException(
                'Gagal mengirim data ke broker MQTT. Periksa koneksi broker lalu coba lagi.',
            );
        }
    }
}
