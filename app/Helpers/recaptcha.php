<?php
/**
 * Funcions del reCAPTCHA v2 (casella "No sóc un robot"): es demana després de 3 intents de login fallits.
 * El comptador d'intents viu a la SESSIÓ (si l'usuari esborra les cookies, es posa a zero).
 */

const RECAPTCHA_VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';
const RECAPTCHA_AFTER_FAILS = 3;

/** Claus del reCAPTCHA llegides de config/config.php (no estan escrites al codi). */
function recaptchaConfig(): array
{
    static $keys = null;
    if ($keys === null) {
        $config = require ROOT_PATH . '/config/config.php';
        $keys = $config['recaptcha'] ?? [];
    }
    return $keys;
}

/** Clau pública (site key) que es posa al formulari. */
function recaptchaSiteKey(): string
{
    return (string) (recaptchaConfig()['site_key'] ?? '');
}

/** Nombre d'intents de login fallits d'aquesta sessió. */
function loginFailures(): int
{
    return (int) ($_SESSION['login_failures'] ?? 0);
}

/** Suma un intent fallit. */
function addLoginFailure(): void
{
    $_SESSION['login_failures'] = loginFailures() + 1;
}

/** Posa el comptador a zero (en un login correcte). */
function resetLoginFailures(): void
{
    unset($_SESSION['login_failures']);
}

/** True si ja hi ha prou intents fallits i cal resoldre el captcha. */
function recaptchaRequired(): bool
{
    return loginFailures() >= RECAPTCHA_AFTER_FAILS;
}

/**
 * Comprova la resposta del captcha (camp g-recaptcha-response) contra el servidor de Google.
 * Qualsevol problema (camp buit, sense xarxa, resposta estranya) es tracta com a captcha NO vàlid.
 * El tercer paràmetre només serveix per provar el cas "sense xarxa" als tests.
 */
function verifyRecaptcha(mixed $response, string $url = RECAPTCHA_VERIFY_URL): bool
{
    $secret = (string) (recaptchaConfig()['secret_key'] ?? '');
    if (!is_string($response) || $response === '' || $secret === '' || !function_exists('curl_init')) {
        return false;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'secret'   => $secret,
            'response' => $response,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $body = curl_exec($ch);
    curl_close($ch);

    if ($body === false) {
        return false;   // no hi ha connexió amb Google
    }
    $data = json_decode((string) $body, true);
    return is_array($data) && ($data['success'] ?? false) === true;
}
