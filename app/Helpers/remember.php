<?php
/**
 * Funcions del "recorda'm": token aleatori en una cookie, i a la BD només el seu hash sha256.
 * La contrasenya mai es guarda. El token es renova cada cop que s'utilitza.
 */

const REMEMBER_COOKIE = 'osu_remember';
const REMEMBER_DAYS = 30;

/** Hash sha256 d'un token (és el que es guarda a la BD). */
function rememberHash(string $token): string
{
    return hash('sha256', $token);
}

/** Un token vàlid són 64 caràcters hexadecimals (32 bytes aleatoris). */
function isValidRememberToken(mixed $token): bool
{
    return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
}

/** Envia la cookie del recorda'm amb les mateixes opcions de seguretat que la de sessió. */
function setRememberCookie(string $token, int $expires): void
{
    setcookie(REMEMBER_COOKIE, $token, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',   // només HTTPS quan n'hi ha
        'httponly' => true,       // JavaScript no pot llegir la cookie
        'samesite' => 'Lax',
    ]);
}

/** Esborra la cookie del navegador (i del $_COOKIE d'aquesta petició). */
function clearRememberCookie(): void
{
    setRememberCookie('', time() - 3600);
    unset($_COOKIE[REMEMBER_COOKIE]);
}

/** Crea un token nou per a l'usuari, el guarda (només el hash) i envia la cookie. Caduca als 30 dies. */
function rememberUser(int $userId): void
{
    RememberToken::deleteExpired(date('Y-m-d H:i:s'));   // aprofitem per netejar els caducats

    $token = bin2hex(random_bytes(32));
    $expires = time() + REMEMBER_DAYS * 24 * 60 * 60;
    RememberToken::create($userId, rememberHash($token), date('Y-m-d H:i:s', $expires));
    setRememberCookie($token, $expires);
}

/**
 * Si no hi ha sessió però hi ha cookie de recorda'm vàlida, inicia la sessió amb loginUser().
 * El token usat s'esborra i se'n crea un de nou (renovació). Si el token no és vàlid o ha caducat,
 * només s'esborra la cookie, sense cap error.
 */
function rememberAutoLogin(): void
{
    if (isLoggedIn() || !isset($_COOKIE[REMEMBER_COOKIE])) {
        return;
    }
    $token = $_COOKIE[REMEMBER_COOKIE];
    if (!isValidRememberToken($token)) {
        clearRememberCookie();
        return;
    }

    $row = RememberToken::findValid(rememberHash($token), date('Y-m-d H:i:s'));
    $user = $row === null ? null : User::findById((int) $row['user_id']);
    if ($user === null) {
        // token desconegut, caducat o d'un usuari que ja no hi és
        RememberToken::deleteByHash(rememberHash($token));
        clearRememberCookie();
        return;
    }

    RememberToken::deleteByHash(rememberHash($token));   // el token vell ja no serveix
    loginUser($user);
    removeFlash(Session::EXPIRED_MESSAGE);               // la sessio s ha recuperat: l avis de caducitat ja no val
    rememberUser((int) $user['id']);                     // token nou (renovació)
}

/** Logout: esborra el token d'aquest navegador de la BD i la cookie. */
function forgetRemember(): void
{
    if (isset($_COOKIE[REMEMBER_COOKIE]) && isValidRememberToken($_COOKIE[REMEMBER_COOKIE])) {
        RememberToken::deleteByHash(rememberHash($_COOKIE[REMEMBER_COOKIE]));
    }
    clearRememberCookie();
}
