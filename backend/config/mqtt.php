<?php

return [
    /*
    |--------------------------------------------------------------------------
    | MQTT Broker
    |--------------------------------------------------------------------------
    | broker.emqx.io adalah broker publik. Untuk produksi, gunakan broker
    | privat dengan autentikasi/ACL dan set MQTT_ENABLED=true.
    */
    'enabled' => filter_var(env('MQTT_ENABLED', true), FILTER_VALIDATE_BOOL),
    'host' => env('MQTT_HOST', 'broker.emqx.io'),
    'port' => (int) env('MQTT_PORT', 1883),
    'username' => env('MQTT_USERNAME'),
    'password' => env('MQTT_PASSWORD'),
    'tls' => filter_var(env('MQTT_TLS', false), FILTER_VALIDATE_BOOL),
    'client_id_prefix' => env('MQTT_CLIENT_ID_PREFIX', 'smart-irrigation-backend'),
    'connect_timeout' => (int) env('MQTT_CONNECT_TIMEOUT', 5),
    'socket_timeout' => (int) env('MQTT_SOCKET_TIMEOUT', 5),
    'publish_timeout' => (int) env('MQTT_PUBLISH_TIMEOUT', 5),

    'topics' => [
        'config' => env('MQTT_TOPIC_CONFIG', 'smart-irrigation/config'),
        'pump_on' => env('MQTT_TOPIC_PUMP_ON', 'smart-irrigation/pump/on'),
        'pump_off' => env('MQTT_TOPIC_PUMP_OFF', 'smart-irrigation/pump/off'),
        'pump_emergency' => env('MQTT_TOPIC_PUMP_EMERGENCY', 'smart-irrigation/pump/emergency-stop'),
    ],

    'qos' => 1,
];
