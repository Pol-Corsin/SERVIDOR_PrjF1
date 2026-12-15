<?php
/**
 * Plantilla de configuració. Copia aquest fitxer com a config/config.php i ajusta'l.
 * config/config.php NO es puja a Git (vegeu .gitignore).
 *
 * Valors per defecte de XAMPP: usuari "root" i contrasenya buida.
 */
return [
    'db' => [
        'host'     => 'localhost',
        'name'     => 'pt05_pol_corsin',   // mateix nom que a database/pt05_pol_corsin.sql
        'user'     => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
    ],
    // Claus de PROVA oficials de Google (el captcha sempre es considera vàlid). Per a producció, cal registrar-ne de pròpies.
    'recaptcha' => [
        'site_key'   => '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI',
        'secret_key' => '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe',
    ],
    'session' => [
        'name'            => 'OSUSCORESID',
        'inactivity_time' => 45 * 60,      // 45 minuts d'inactivitat (mínim exigit: 40)
    ],
];
