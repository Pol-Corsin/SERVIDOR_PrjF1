<?php
/**
 * Model Score: accés a la taula `scores`. Només consultes preparades amb PDO.
 */
class Score
{
    /** Rangs vàlids (coincideixen amb l'ENUM de la BD). */
    public const RANKS = ['SS', 'S', 'A', 'B', 'C', 'D'];

    /** Scores per pàgina del llistat: valors permesos i valor per defecte. */
    public const PAGE_SIZES = [2, 4, 6, 10];
    public const DEFAULT_PER_PAGE = 6;

    /** Màxim de scores per usuari (evita que algú ompli la base de dades). */
    public const MAX_PER_USER = 100;

    /**
     * Ordenacions permeses: clau de la URL => columna de la BD i direccio per defecte
     * (llista blanca; mai s'insereix text de l'usuari a l'SQL).
     */
    public const SORTS = [
        'recent' => ['label' => 'Data', 'column' => 's.created_at', 'dir' => 'desc'],
        'title' => ['label' => 'Títol', 'column' => 's.beatmap_title', 'dir' => 'asc'],
        'pp' => ['label' => 'PP', 'column' => 's.pp', 'dir' => 'desc'],
        'score' => ['label' => 'Score', 'column' => 's.score', 'dir' => 'desc'],
        'accuracy' => ['label' => 'Precisió', 'column' => 's.accuracy', 'dir' => 'desc'],
    ];

    /** Direccions permeses: valor de la URL => text de l'etiqueta (llista blanca). */
    public const DIRS = ['asc' => 'Ascendent', 'desc' => 'Descendent'];

    /**
     * Columnes de les consultes de lectura. `player_rank` és la posició del jugador segons
     * la suma de PP de les seves scores publicades (1 = més PP).
     */
    private const SELECT = 's.id, s.user_id, s.beatmap_title, s.artist, s.difficulty_name, s.mapper,
        s.star_rating, s.bpm, s.cs, s.ar, s.score, s.accuracy, s.pp, s.max_combo,
        s.count_300, s.count_100, s.count_50, s.count_miss, s.rank_result, s.image_path, s.official_url, s.is_published,
        s.created_at, s.updated_at, u.username, u.avatar,
        CASE WHEN s.user_id IS NULL THEN NULL ELSE
          (SELECT COUNT(*) + 1 FROM (SELECT user_id, SUM(pp) AS total FROM scores WHERE is_published = 1 AND user_id IS NOT NULL GROUP BY user_id) t
            WHERE t.total > (SELECT COALESCE(SUM(pp), 0) FROM scores WHERE is_published = 1 AND user_id = s.user_id)) END AS player_rank,
        CASE WHEN s.user_id IS NULL THEN NULL ELSE
          (SELECT COALESCE(SUM(pp), 0) FROM scores WHERE is_published = 1 AND user_id = s.user_id) END AS player_pp';

    // LEFT JOIN: una score sense propietari (user_id NULL, usuari eliminat) tambe s ha de poder llistar
    private const FROM = ' FROM scores s LEFT JOIN users u ON u.id = s.user_id ';

    private static function rankFilter(?string $rank): array
    {
        if ($rank !== null && in_array($rank, self::RANKS, true)) {
            return [' AND s.rank_result = :rank', [':rank' => $rank]];
        }
        return ['', []];
    }

    /**
     * Filtre de cerca: el text apareix al títol, a l'artista o al mapper. Els caràcters especials de LIKE
     * (% _ i el caràcter d'escapada !) s'escapen perquè es busquin com a text normal. Tot va amb paràmetres.
     */
    private static function searchFilter(string $q): array
    {
        if ($q === '') {
            return ['', []];
        }
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        return [
            " AND (s.beatmap_title LIKE :q1 ESCAPE '!' OR s.artist LIKE :q2 ESCAPE '!' OR s.mapper LIKE :q3 ESCAPE '!')",
            [':q1' => $like, ':q2' => $like, ':q3' => $like],
        ];
    }

    /** Filtres del llistat junts: rang i cerca. */
    private static function filters(?string $rank, string $q): array
    {
        [$rankSql, $rankParams] = self::rankFilter($rank);
        [$searchSql, $searchParams] = self::searchFilter($q);
        return [$rankSql . $searchSql, $rankParams + $searchParams];
    }

    /** Nombre de scores publicades (amb filtre de rang i cerca opcionals). */
    public static function countPublished(?string $rank = null, string $q = ''): int
    {
        [$where, $params] = self::filters($rank, $q);
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM scores s WHERE s.is_published = 1' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Direccio efectiva: la demanada si es valida; si no, la per defecte de l'ordenacio. */
    public static function effectiveDir(string $sort, ?string $dir): string
    {
        $opt = self::SORTS[$sort] ?? self::SORTS['recent'];
        return isset(self::DIRS[$dir]) ? $dir : $opt['dir'];
    }

    /** Una pàgina de scores publicades, amb ordenació, filtre de rang i cerca (valors desconeguts s'ignoren). */
    public static function listPublished(string $sort = 'recent', ?string $rank = null, int $page = 1, int $perPage = self::DEFAULT_PER_PAGE, ?string $dir = null, string $q = ''): array
    {
        $perPage = in_array($perPage, self::PAGE_SIZES, true) ? $perPage : self::DEFAULT_PER_PAGE;
        // columna i direccio surten de les llistes blanques, mai directament de la URL
        $column = (self::SORTS[$sort] ?? self::SORTS['recent'])['column'];
        $direction = strtoupper(self::effectiveDir($sort, $dir));
        $orderBy = $column . ' ' . $direction . ', s.id ' . $direction;
        [$where, $params] = self::filters($rank, $q);
        $sql = 'SELECT ' . self::SELECT . self::FROM . 'WHERE s.is_published = 1' . $where
            . ' ORDER BY ' . $orderBy . ' LIMIT :limit OFFSET :offset';

        $stmt = Database::connection()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Les últimes N scores publicades (per a la pàgina d'inici). */
    public static function latestPublished(int $limit): array
    {
        $sql = 'SELECT ' . self::SELECT . self::FROM . 'WHERE s.is_published = 1 ORDER BY s.created_at DESC, s.id DESC LIMIT :limit';
        $stmt = Database::connection()->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** La score publicada amb més PP (peça destacada de l'inici). */
    public static function topPublished(): ?array
    {
        $sql = 'SELECT ' . self::SELECT . self::FROM . 'WHERE s.is_published = 1 ORDER BY s.pp DESC, s.id DESC LIMIT 1';
        $row = Database::connection()->query($sql)->fetch();
        return $row === false ? null : $row;
    }

    /** Una score publicada pel seu id, o null si no existeix / no és pública. */
    public static function findPublished(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT ' . self::SELECT . self::FROM . 'WHERE s.id = :id AND s.is_published = 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Una score per id, publicada o no (per a l'edició; el controlador comprova la propietat). */
    public static function findById(int $id): ?array
    {
        $stmt = Database::connection()->prepare('SELECT ' . self::SELECT . self::FROM . 'WHERE s.id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Totes les scores d'un usuari (publicades o no), de la més recent a la més antiga. */
    public static function listByUser(int $userId): array
    {
        $stmt = Database::connection()->prepare('SELECT ' . self::SELECT . self::FROM . 'WHERE s.user_id = :uid ORDER BY s.created_at DESC, s.id DESC');
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    /** True si la score existeix i pertany a l'usuari (una score amb user_id NULL no es de ningu). */
    public static function isOwnedBy(int $scoreId, int $userId): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM scores WHERE id = :id AND user_id = :uid LIMIT 1');
        $stmt->execute([':id' => $scoreId, ':uid' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Actualitza una score. La clàusula `user_id = :uid` és una SEGONA barrera de seguretat:
     * encara que el controlador fallés, mai es modificaria la score d'un altre usuari.
     * $userId = null NOMÉS el passa el controlador quan l'usuari de la sessió és admin: llavors no hi ha aquesta condició.
     * No es poden canviar id, user_id ni created_at. Retorna les files afectades.
     */
    public static function update(int $id, ?int $userId, array $d): int
    {
        $sql = 'UPDATE scores SET beatmap_title = :beatmap_title, artist = :artist, difficulty_name = :difficulty_name,
                    mapper = :mapper, star_rating = :star_rating, bpm = :bpm, cs = :cs, ar = :ar,
                    score = :score, accuracy = :accuracy, pp = :pp, max_combo = :max_combo,
                    count_300 = :count_300, count_100 = :count_100, count_50 = :count_50, count_miss = :count_miss,
                    rank_result = :rank_result, image_path = :image_path, official_url = :official_url, is_published = :is_published
                WHERE id = :id' . ($userId === null ? '' : ' AND user_id = :uid');
        $stmt = Database::connection()->prepare($sql);
        $params = [
            ':beatmap_title' => $d['beatmap_title'],
            ':artist' => $d['artist'],
            ':difficulty_name' => $d['difficulty_name'],
            ':mapper' => $d['mapper'],
            ':star_rating' => $d['star_rating'],
            ':bpm' => $d['bpm'],
            ':cs' => $d['cs'],
            ':ar' => $d['ar'],
            ':score' => $d['score'],
            ':accuracy' => $d['accuracy'],
            ':pp' => $d['pp'],
            ':max_combo' => $d['max_combo'],
            ':count_300' => $d['count_300'],
            ':count_100' => $d['count_100'],
            ':count_50' => $d['count_50'],
            ':count_miss' => $d['count_miss'],
            ':rank_result' => $d['rank_result'],
            ':image_path' => $d['image_path'],
            ':official_url' => $d['official_url'],
            ':is_published' => $d['is_published'],
            ':id' => $id,
        ];
        if ($userId !== null) {
            $params[':uid'] = $userId;
        }
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** Nombre de scores d'un usuari (per limitar-ne la creació). */
    public static function countByUser(int $userId): int
    {
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM scores WHERE user_id = :uid');
        $stmt->execute([':uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Crea una score. El propietari ($userId) arriba SEMPRE de la sessió, mai del formulari.
     * Retorna l'id nou.
     */
    public static function create(int $userId, array $d): int
    {
        $sql = 'INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, mapper, star_rating, bpm, cs, ar,
                    score, accuracy, pp, max_combo, count_300, count_100, count_50, count_miss, rank_result, image_path, official_url, is_published)
                VALUES (:uid, :beatmap_title, :artist, :difficulty_name, :mapper, :star_rating, :bpm, :cs, :ar,
                    :score, :accuracy, :pp, :max_combo, :count_300, :count_100, :count_50, :count_miss, :rank_result, :image_path, :official_url, :is_published)';
        $pdo = Database::connection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':uid' => $userId,
            ':beatmap_title' => $d['beatmap_title'],
            ':artist' => $d['artist'],
            ':difficulty_name' => $d['difficulty_name'],
            ':mapper' => $d['mapper'],
            ':star_rating' => $d['star_rating'],
            ':bpm' => $d['bpm'],
            ':cs' => $d['cs'],
            ':ar' => $d['ar'],
            ':score' => $d['score'],
            ':accuracy' => $d['accuracy'],
            ':pp' => $d['pp'],
            ':max_combo' => $d['max_combo'],
            ':count_300' => $d['count_300'],
            ':count_100' => $d['count_100'],
            ':count_50' => $d['count_50'],
            ':count_miss' => $d['count_miss'],
            ':rank_result' => $d['rank_result'],
            ':image_path' => $d['image_path'],
            ':official_url' => $d['official_url'],
            ':is_published' => $d['is_published'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * Elimina una score. Igual que update(): la condició `user_id = :uid` impedeix esborrar
     * la score d'un altre usuari encara que el controlador fallés. $userId = null només per a l'admin.
     * Retorna les files esborrades.
     */
    public static function delete(int $id, ?int $userId): int
    {
        if ($userId === null) {
            $stmt = Database::connection()->prepare('DELETE FROM scores WHERE id = :id');
            $stmt->execute([':id' => $id]);
        } else {
            $stmt = Database::connection()->prepare('DELETE FROM scores WHERE id = :id AND user_id = :uid');
            $stmt->execute([':id' => $id, ':uid' => $userId]);
        }
        return $stmt->rowCount();
    }
}
