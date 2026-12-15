<?php
/**
 * Model RememberToken: accés a la taula `remember_tokens` ("recorda'm"). Només consultes preparades.
 * A la BD només es guarda el hash sha256 del token, mai el token en clar.
 */
class RememberToken
{
    /** Guarda el hash d'un token nou per a un usuari, amb la seva data de caducitat. */
    public static function create(int $userId, string $tokenHash, string $expiresAt): void
    {
        $stmt = Database::connection()->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (:uid, :h, :exp)');
        $stmt->execute([':uid' => $userId, ':h' => $tokenHash, ':exp' => $expiresAt]);
    }

    /** Busca un token no caducat pel seu hash. Retorna la fila (id, user_id) o null. */
    public static function findValid(string $tokenHash, string $now): ?array
    {
        $stmt = Database::connection()->prepare('SELECT id, user_id FROM remember_tokens WHERE token_hash = :h AND expires_at > :now LIMIT 1');
        $stmt->execute([':h' => $tokenHash, ':now' => $now]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Esborra un token pel seu hash (logout, renovació o token invàlid). */
    public static function deleteByHash(string $tokenHash): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM remember_tokens WHERE token_hash = :h');
        $stmt->execute([':h' => $tokenHash]);
    }

    /** Esborra tots els tokens d'un usuari (en canviar la contrasenya: tanca els "recorda'm" d'altres dispositius). */
    public static function deleteByUser(int $userId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM remember_tokens WHERE user_id = :uid');
        $stmt->execute([':uid' => $userId]);
    }

    /** Esborra tots els tokens caducats (neteja que es fa cada cop que se'n crea un de nou). */
    public static function deleteExpired(string $now): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM remember_tokens WHERE expires_at <= :now');
        $stmt->execute([':now' => $now]);
    }
}
