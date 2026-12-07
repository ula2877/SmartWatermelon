<?php

namespace App\Exceptions;

use RuntimeException;

class MqttPublishException extends RuntimeException
{
    public function __construct(string $message = 'Gagal mengirim pesan ke broker MQTT.')
    {
        parent::__construct($message);
    }
}
