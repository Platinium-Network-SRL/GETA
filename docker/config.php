<?php
// Configurația pentru Docker. Fără secrete: valorile vin din .env prin compose.yaml.
$env = static function (string $name): string {
    $v = getenv($name);
    if ($v === false || $v === '') throw new RuntimeException("Lipsește variabila $name; verifică fișierul .env");
    return $v;
};
return [
    'base_url'        => $env('BASE_URL'),
    'db'              => ['dsn' => 'mysql:host=' . $env('DB_HOST') . ';dbname=registratura;charset=utf8mb4', 'user' => 'registratura', 'pass' => $env('DB_PASSWORD')],
    'app_key'         => $env('APP_KEY'),
    'storage'         => __DIR__ . '/../storage',
    'timezone'        => 'Europe/Bucharest',
    'trusted_proxies' => [],
    'max_upload_mb'   => 50,
    'ocr_languages'   => 'ron+eng',
    'clamav'          => false,
    'smtp'            => [ // host gol = nu se trimit e-mailuri de pe laptop
        'host' => '', 'port' => 587, 'security' => 'starttls',
        'user' => '', 'pass' => '', 'from' => 'registratura@example.ro', 'from_name' => 'Registratură',
    ],
];
