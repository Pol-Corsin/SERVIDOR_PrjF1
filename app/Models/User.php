<?php
/**
 * Model User: accés a la taula `users`. Només consultes preparades.
 */
class User
{
    public static function findByUsername(string $username): ?array
    {
        $stmt = Database::connection()->prepare('SELECT id, username, password_hash, avatar, role FROM users WHERE username = :u LIMIT 1');
        $stmt->execute([':u' => $username]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Un usuari (id, username, avatar, rol i data d'alta) pel seu id, o null si no existeix. */
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT id, username, avatar, role, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Tots els usuaris amb el nombre de scores que tenen (per al panell d'administració). */
    public static function listWithScoreCount(): array
    {
        $sql = 'SELECT u.id, u.username, u.avatar, u.role, u.created_at, COUNT(s.id) AS score_count
                FROM users u LEFT JOIN scores s ON s.user_id = u.id
                GROUP BY u.id, u.username, u.avatar, u.role, u.created_at
                ORDER BY u.created_at, u.id';
        return Database::connection()->query($sql)->fetchAll();
    }

    /**
     * Esborra un usuari. La condició `role <> 'admin'` és una segona barrera: mai s'esborra un administrador.
     * Les seves scores es queden amb user_id NULL (ON DELETE SET NULL) i els seus tokens s'esborren (CASCADE).
     * Retorna les files esborrades.
     */
    public static function delete(int $id): int
    {
        $stmt = Database::connection()->prepare("DELETE FROM users WHERE id = :id AND role <> 'admin'");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount();
    }

    /** El nom d'usuari ja està en ús? $exceptId serveix per ignorar el propi usuari (editar el perfil). */
    public static function usernameExists(string $username, ?int $exceptId = null): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM users WHERE username = :u AND id <> :id LIMIT 1');
        $stmt->execute([':u' => $username, ':id' => $exceptId ?? 0]);
        return $stmt->fetchColumn() !== false;
    }

    /** Hash de la contrasenya d'un usuari (per comprovar la contrasenya actual), o null si no existeix. */
    public static function passwordHashById(int $id): ?string
    {
        $stmt = Database::connection()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $hash = $stmt->fetchColumn();
        return $hash === false ? null : (string) $hash;
    }

    /**
     * Actualitza el perfil: nom d'usuari i avatar (ruta o null). Si $passwordHash no és null, també la contrasenya.
     * Retorna false si el nom ja el té un altre usuari (restricció UNIQUE).
     */
    public static function updateProfile(int $id, string $username, ?string $avatar, ?string $passwordHash): bool
    {
        try {
            $stmt = Database::connection()->prepare(
                'UPDATE users SET username = :u, avatar = :a, password_hash = COALESCE(:h, password_hash) WHERE id = :id'
            );
            $stmt->execute([':u' => $username, ':a' => $avatar, ':h' => $passwordHash, ':id' => $id]);
            return true;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { // violació d'UNIQUE
                return false;
            }
            throw $e;
        }
    }

    /**
     * Crea un usuari. Rep el HASH de la contrasenya, mai el text pla.
     * Retorna false si el nom ja existeix (restricció UNIQUE: cobreix dues peticions simultànies).
     */
    public static function create(string $username, string $passwordHash): bool
    {
        try {
            $stmt = Database::connection()->prepare('INSERT INTO users (username, password_hash) VALUES (:u, :h)');
            $stmt->execute([':u' => $username, ':h' => $passwordHash]);
            return true;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') { // violació d'UNIQUE
                return false;
            }
            throw $e;
        }
    }

    public static function updatePasswordHash(int $id, string $hash): void
    {
        $stmt = Database::connection()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
        $stmt->execute([':h' => $hash, ':id' => $id]);
    }
}
