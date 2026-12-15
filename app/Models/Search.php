<?php
/**
 * Model Search: historial de cerques del llistat de scores (taula `searches`). Només consultes preparades.
 */
class Search
{
    /** Desa una cerca. $userId és null si no hi havia sessió. */
    public static function create(?int $userId, string $text): void
    {
        $stmt = Database::connection()->prepare('INSERT INTO searches (user_id, query_text) VALUES (:uid, :q)');
        $stmt->execute([':uid' => $userId, ':q' => $text]);
    }

    /** Els textos de les últimes cerques d'un usuari (sense repetir-los), de la més recent a la més antiga. */
    public static function recentByUser(int $userId, int $limit): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT query_text FROM searches WHERE user_id = :uid GROUP BY query_text ORDER BY MAX(id) DESC LIMIT :limit'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
