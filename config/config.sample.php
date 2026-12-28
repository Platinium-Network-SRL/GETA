<?php
// Copiat automat de install.sh ca config.php. Fișierul conține secrete: 0640 root:www-data.
return [
    'base_url'        => 'https://registratura.example.ro',
    'db'              => ['dsn' => 'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=registratura;charset=utf8mb4', 'user' => 'registratura', 'pass' => ''],
    'app_key'         => '',            // 64 caractere hex; semnează auditul și criptează secretele 2FA. Nu se schimbă după instalare.
    'storage'         => __DIR__ . '/../storage',
    'timezone'        => 'Europe/Bucharest',
    'trusted_proxies' => [],            // ex. ['10.0.0.5'] - IP-ul exact al reverse proxy-ului
    'max_upload_mb'   => 50,
    'ocr_languages'   => 'ron+eng',
    'clamav'          => false,         // true = scanează cu clamdscan; dacă scanarea eșuează, fișierul e respins
    'smtp'            => [              // host gol = fără e-mail, doar notificări în aplicație
        'host' => '', 'port' => 587, 'security' => 'starttls', // starttls | ssl | none
        'user' => '', 'pass' => '', 'from' => 'registratura@example.ro', 'from_name' => 'Registratură',
    ],
];
