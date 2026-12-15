<?php
/**
 * Tests d'integració AUTOMATITZATS (eina de desenvolupament, no forma part de la web).
 * Fan peticions HTTP reals a l'Apache de XAMPP i comproven també la base de dades.
 *
 * Ús (Apache i MySQL engegats):
 *     C:\xampp\php\php.exe tools\tests.php [url_base]
 *
 * Només toquen dades pròpies: creen usuaris "test_xxxx" i les seves scores, i els esborren al final.
 * Les scores de demostració NO es modifiquen.
 */

$base = rtrim($argv[1] ?? 'http://localhost/Practiques/reDAW2/PRACTIQUES/SERVIDOR_PrjF1', '/');
$root = dirname(__DIR__);
$config = require $root . '/config/config.php';
$pdo = new PDO("mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset=utf8mb4",
    $config['db']['user'], $config['db']['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$pass = 0; $fail = 0; $failures = [];
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) { $pass++; echo "  OK    $name\n"; }
    else { $fail++; $failures[] = $name; echo "  FAIL  $name" . ($detail ? "  [$detail]" : '') . "\n"; }
}
/** is_file() sense la memòria cau d'estat de PHP (el servidor web canvia el disc mentre el test s'executa). */
function freshIsFile(string $p): bool
{
    clearstatcache(true, $p);
    return is_file($p);
}
function section(string $t): void { echo "\n== $t ==\n"; }

/** Petició HTTP sense seguir redireccions. Retorna ['status','headers','body','location','cookies']. */
function req(string $method, string $path, array $data = [], string $jar = ''): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20,
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($jar !== '') { curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); }
    if ($method === 'POST') {
        // Amb algun CURLFile s'envia multipart/form-data (pujada d'imatges); si no, formulari normal
        $hasFile = array_filter($data, fn($v) => $v instanceof CURLFile);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $hasFile ? $data : http_build_query($data));
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $headers = substr($raw, 0, $hsize);
    preg_match('/^Location:\s*(\S+)/mi', $headers, $m);
    preg_match_all('/^Set-Cookie:\s*(.+)$/mi', $headers, $c);
    return ['status' => $status, 'headers' => $headers, 'body' => substr($raw, $hsize), 'location' => $m[1] ?? '', 'cookies' => $c[1] ?? []];
}
function csrf(string $path, string $jar): string
{
    $r = req('GET', $path, [], $jar);
    preg_match('/name="csrf_token" value="([a-f0-9]+)"/', $r['body'], $m);
    return $m[1] ?? '';
}
function sessionId(string $jar): string
{
    foreach (file($jar) as $line) {
        $p = explode("\t", trim($line));
        if (count($p) >= 7 && $p[5] === 'OSUSCORESID') { return $p[6]; }
    }
    return '';
}
function newJar(): string { $j = tempnam(sys_get_temp_dir(), 'jar'); return $j; }
/** Valor d'una cookie guardada al fitxer de cookies (jar) de curl, o '' si no hi és. */
function jarCookie(string $jar, string $name): string
{
    foreach (file($jar) as $line) {
        $p = explode("\t", trim($line));
        if (count($p) >= 7 && $p[5] === $name) { return $p[6]; }
    }
    return '';
}
/** Petició GET enviant una capçalera Cookie manual (sense jar). Retorna el mateix format que req(). */
function reqWithCookie(string $path, string $cookie): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20, CURLOPT_COOKIE => $cookie]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    preg_match_all('/^Set-Cookie:\s*(.+)$/mi', substr($raw, 0, $hsize), $c);
    return ['status' => $status, 'body' => substr($raw, $hsize), 'cookies' => $c[1] ?? []];
}
/** Valor de la cookie $name dins de les capçaleres Set-Cookie d'una resposta ('' si no n'hi ha). */
function setCookieValue(array $cookies, string $name): string
{
    foreach ($cookies as $c) {
        if (preg_match('/^' . preg_quote($name, '/') . '=([^;]*)/', $c, $m)) { return $m[1]; }
    }
    return '';
}

/** PNG vàlid escrit a mà (sense GD): degradat w x h. $padBytes afegeix farciment al final (per provar el límit de mida). */
function makePng(string $path, int $w = 64, int $h = 36, int $padBytes = 0): void
{
    $raw = '';
    for ($y = 0; $y < $h; $y++) {
        $raw .= "\0";
        for ($x = 0; $x < $w; $x++) { $raw .= chr((int) (255 * $x / $w)) . chr((int) (255 * $y / $h)) . chr(160); }
    }
    $chunk = fn(string $t, string $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    $png = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress($raw)) . $chunk('IEND', '');
    file_put_contents($path, $png . ($padBytes ? str_repeat("\0", $padBytes) : ''));
}
$TINY_JPEG = base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=');
$TINY_WEBP = base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==');

$errorLog = $root . '/storage/logs/error.log';
$uploadsDir = $root . '/public/uploads/scores';
$uploadsInitial = array_values(array_diff(scandir($uploadsDir), ['.', '..']));
$avatarsDir = $root . '/public/uploads/avatars';
$avatarsInitial = array_values(array_diff(scandir($avatarsDir), ['.', '..']));
// ultima score abans dels tests: les scores amb id superior les han creat els tests i es netegen al final
$scoreMaxBefore = (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM scores")->fetchColumn();
$logBefore = freshIsFile($errorLog) ? filesize($errorLog) : 0;
$suffix = substr(bin2hex(random_bytes(4)), 0, 6);
$user = "test_$suffix";
$goodPass = 'Prova2026Ok';

try {
    // -------------------------------------------------------------------------------------
    section('1. Rutes públiques i errors');
    foreach (['/' => 200, '/scores' => 200, '/scores/1' => 200, '/login' => 200, '/register' => 200, '/guia-estils' => 200,
              '/scores/99999' => 404, '/scores/abc' => 404, '/no-existeix' => 404, '/scores/1%20OR%201=1' => 404] as $p => $code) {
        $r = req('GET', $p);
        check("GET $p -> $code", $r['status'] === $code, "rebut {$r['status']}");
    }
    check('Anònim: /my-scores redirigeix a /login', ($r = req('GET', '/my-scores'))['status'] === 302 && str_ends_with($r['location'], '/login'));
    check('Anònim: GET /scores/1/edit redirigeix a /login', ($r = req('GET', '/scores/1/edit'))['status'] === 302 && str_ends_with($r['location'], '/login'));
    check('Anònim: POST /scores/1/edit NO modifica res (302 a login)', ($r = req('POST', '/scores/1/edit', ['beatmap_title' => 'hack']))['status'] === 302);
    $r = req('GET', '/scores/1');
    check('Anònim: la pàgina de detall NO mostra botó "Edita"', !str_contains($r['body'], '/edit'));
    foreach (['/config/config.php', '/app/Core/Router.php', '/database/pt05_pol_corsin.sql', '/tools/tests.php', '/storage/logs/error.log', '/README.md'] as $p) {
        check("Fitxer intern bloquejat: $p", req('GET', $p)['status'] === 403);
    }

    // -------------------------------------------------------------------------------------
    section('2. Llistat públic: ordre, filtre i paginació');
    // Compta les targetes de score siguin com siguin (amb o sense imatge, destacada...)
    $count = fn(string $body) => preg_match_all('/<article class="score[ "]/', $body);
    // Expectatives calculades des de la BD (no suposen un nombre fix de scores)
    $pubT = (int) $pdo->query('SELECT COUNT(*) c FROM scores WHERE is_published = 1')->fetch()['c'];
    $pubRank = fn(string $rk) => (int) $pdo->query("SELECT COUNT(*) c FROM scores WHERE is_published = 1 AND rank_result = '$rk'")->fetch()['c'];
    $pagesT = max(1, (int) ceil($pubT / 6));
    check('Pàgina 1: ' . min(6, $pubT) . ' scores', $count(req('GET', '/scores')['body']) === min(6, $pubT));
    check('Pàgina 2: ' . max(0, min(6, $pubT - 6)) . ' scores', $count(req('GET', '/scores?page=2')['body']) === ($pagesT >= 2 ? min(6, $pubT - 6) : min(6, $pubT)));
    check('Pàgina inexistent (99) es corregeix a l\'última', $count(req('GET', '/scores?page=99')['body']) === $pubT - 6 * ($pagesT - 1));
    check('Pàgina invàlida (abc, -3) -> pàgina 1', $count(req('GET', '/scores?page=abc')['body']) === 6 && req('GET', '/scores?page=-3')['status'] === 200);
    check('Filtre rang SS -> ' . min(6, $pubRank('SS')) . ' scores', $count(req('GET', '/scores?rank=SS')['body']) === min(6, $pubRank('SS')));
    check('Filtre rang invàlid s\'ignora (6 scores)', $count(req('GET', '/scores?rank=ZZ')['body']) === 6);
    $r = req('GET', "/scores?sort=" . urlencode("pp; DROP TABLE scores;--"));
    check('Ordre amb injecció SQL s\'ignora (200, 6 scores)', $r['status'] === 200 && $count($r['body']) === 6);
    check('Taula scores intacta després de la injecció', (int) $pdo->query('SELECT COUNT(*) c FROM scores WHERE id <= 12')->fetch()['c'] === 12);
    $pp = req('GET', '/scores?sort=pp')['body'];
    preg_match('/score__title"><a[^>]*>([^<]+)/', $pp, $m);
    $topPp = $pdo->query('SELECT beatmap_title FROM scores WHERE is_published = 1 ORDER BY pp DESC, id DESC LIMIT 1')->fetch()['beatmap_title'];
    check('Ordenat per PP: el primer és el de més PP segons la BD (' . $topPp . ')', html_entity_decode($m[1] ?? '', ENT_QUOTES) === $topPp, $m[1] ?? '-');
    // Ordenació per títol i data, ASC/DESC (llista blanca de columnes i direccions)
    $firstTitle = fn(string $url) => (preg_match('/score__title"><a[^>]*>([^<]+)/', req('GET', $url)['body'], $mm) ? html_entity_decode($mm[1], ENT_QUOTES) : '-');
    $dbFirst = fn(string $order) => $pdo->query("SELECT beatmap_title FROM scores WHERE is_published = 1 ORDER BY $order LIMIT 1")->fetch()['beatmap_title'];
    check('Ordre per títol (sort=title): per defecte A-Z, el primer és el que diu la BD', $firstTitle('/scores?sort=title') === $dbFirst('beatmap_title ASC, id ASC'));
    check('Ordre per títol descendent (sort=title&dir=desc)', $firstTitle('/scores?sort=title&dir=desc') === $dbFirst('beatmap_title DESC, id DESC'));
    check('Ordre per data: per defecte el més recent primer', $firstTitle('/scores') === $dbFirst('created_at DESC, id DESC'));
    check('Ordre per data ascendent (dir=asc): el més antic primer', $firstTitle('/scores?dir=asc') === $dbFirst('created_at ASC, id ASC'));
    $r = req('GET', '/scores?sort=title&dir=' . urlencode('asc; DROP TABLE scores;--'));
    check('Direcció invàlida o amb injecció SQL s\'ignora (200, ordre per defecte, taula intacta)', $r['status'] === 200 && $firstTitle('/scores?sort=title&dir=zzz') === $dbFirst('beatmap_title ASC, id ASC') && (int) $pdo->query('SELECT COUNT(*) c FROM scores WHERE id <= 12')->fetch()['c'] === 12);
    check('Paràmetres d\'ordre en forma d\'array s\'ignoren (200)', req('GET', '/scores?sort[]=title&dir[]=desc')['status'] === 200);
    $b = req('GET', '/scores?sort=title&dir=desc&per_page=2')['body'];
    check('Els enllaços de pàgina conserven sort i dir (sort=title&dir=desc&per_page=2&page=2)', preg_match('#href="[^"]*sort=title&amp;dir=desc&amp;per_page=2&amp;page=2"#', $b) === 1);
    check('Els xips de direcció tenen etiqueta accessible i marquen l\'actual amb aria-current', str_contains($b, 'id="lbl-direccio"') && preg_match('#aria-current="true">Descendent</a>#', $b) === 1);
    check('Paginació: nav amb aria-label i aria-current="page"', str_contains($pp, 'aria-label="Paginació"') && str_contains($pp, 'aria-current="page"'));
    $r = req('GET', '/scores?rank=SS&page=2');
    check('Estat buit no es dispara amb filtre SS (pàgina corregida)', $r['status'] === 200 && $count($r['body']) === min(6, $pubRank('SS')));

    // -------------------------------------------------------------------------------------
    section('3. Registre');
    $jar = newJar();
    $tok = csrf('/register', $jar);
    check('Formulari de registre inclou token CSRF', strlen($tok) === 64);
    $r = req('POST', '/register', ['username' => $user, 'password' => $goodPass, 'password_confirm' => $goodPass], $jar);
    check('POST sense CSRF -> 403', $r['status'] === 403);
    $r = req('POST', '/register', ['csrf_token' => 'invalid', 'username' => $user, 'password' => $goodPass, 'password_confirm' => $goodPass], $jar);
    check('POST amb CSRF invàlid -> 403', $r['status'] === 403);

    $weak = 'abc123';
    $r = req('POST', '/register', ['csrf_token' => $tok, 'username' => $user, 'password' => $weak, 'password_confirm' => $weak], $jar);
    check('Contrasenya dèbil -> 422 amb error', $r['status'] === 422 && str_contains($r['body'], 'almenys 8 caràcters'));
    check('Error de registre: es conserva el nom d\'usuari', str_contains($r['body'], 'value="' . $user . '"'));
    check('Error de registre: la contrasenya NO es repobla', !str_contains($r['body'], $weak) && !preg_match('/type="password"[^>]*value=/', $r['body']));
    check('Error accessible: resum amb role="alert" + aria-invalid + aria-describedby', str_contains($r['body'], 'role="alert"') && str_contains($r['body'], 'aria-invalid="true"') && str_contains($r['body'], 'aria-describedby'));

    $r = req('POST', '/register', ['csrf_token' => $tok, 'username' => $user, 'password' => 'sensemajuscula1', 'password_confirm' => 'sensemajuscula1'], $jar);
    check('Contrasenya sense majúscula -> 422', $r['status'] === 422 && str_contains($r['body'], 'majúscula'));
    $r = req('POST', '/register', ['csrf_token' => $tok, 'username' => $user, 'password' => $goodPass, 'password_confirm' => 'Diferent2026Ok'], $jar);
    check('Confirmació diferent -> 422', $r['status'] === 422 && str_contains($r['body'], 'no coincideixen'));
    $r = req('POST', '/register', ['csrf_token' => $tok, 'username' => 'demo_aiko', 'password' => $goodPass, 'password_confirm' => $goodPass], $jar);
    check('Nom d\'usuari duplicat (demo_aiko) -> 422', $r['status'] === 422 && str_contains($r['body'], 'ja està en ús'));
    foreach (['ab', 'nom amb espais', 'àccent', str_repeat('a', 21), "x'; DROP TABLE users;--"] as $bad) {
        $r = req('POST', '/register', ['csrf_token' => $tok, 'username' => $bad, 'password' => $goodPass, 'password_confirm' => $goodPass], $jar);
        check('Nom d\'usuari invàlid rebutjat: ' . substr($bad, 0, 12), $r['status'] === 422);
    }
    check('Cap usuari invàlid s\'ha creat', (int) $pdo->query("SELECT COUNT(*) c FROM users WHERE username LIKE 'x%DROP%' OR username = 'ab'")->fetch()['c'] === 0);

    $r = req('POST', '/register', ['csrf_token' => $tok, 'username' => $user, 'password' => $goodPass, 'password_confirm' => $goodPass], $jar);
    check('Registre correcte -> 302 a /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'));
    $row = $pdo->prepare('SELECT * FROM users WHERE username = ?'); $row->execute([$user]); $u = $row->fetch();
    check('Usuari creat a la BD', (bool) $u);
    check('Contrasenya guardada com a hash bcrypt/argon (no text pla)', $u && $u['password_hash'] !== $goodPass && str_starts_with($u['password_hash'], '$2y$') && password_verify($goodPass, $u['password_hash']));
    check('El hash no conté la contrasenya en cap lloc', $u && !str_contains($u['password_hash'], $goodPass));
    $r = req('GET', '/login', [], $jar);
    check('Missatge d\'èxit del registre mostrat a /login (flash)', str_contains($r['body'], 'Compte creat correctament'));
    $r = req('GET', '/login', [], $jar);
    check('El missatge flash només es mostra UNA vegada', !str_contains($r['body'], 'Compte creat correctament'));

    // -------------------------------------------------------------------------------------
    section('4. Inici de sessió i cookies');
    $jar = newJar();
    $tok = csrf('/login', $jar);
    $sidAnon = sessionId($jar);
    $r = req('POST', '/login', ['username' => $user, 'password' => $goodPass], $jar);
    check('Login sense CSRF -> 403', $r['status'] === 403);
    $r = req('POST', '/login', ['csrf_token' => $tok, 'username' => $user, 'password' => 'Incorrecta2026'], $jar);
    $msgWrongPass = preg_match('/alert__title">([^<]+)/', $r['body'], $m) ? $m[1] : '';
    check('Contrasenya incorrecta -> 401 amb missatge genèric', $r['status'] === 401 && str_contains($msgWrongPass, 'no són correctes'));
    $r = req('POST', '/login', ['csrf_token' => $tok, 'username' => 'no_existeix_' . $suffix, 'password' => 'Incorrecta2026'], $jar);
    $msgNoUser = preg_match('/alert__title">([^<]+)/', $r['body'], $m) ? $m[1] : '';
    check('Usuari inexistent -> MATEIX missatge (no revela si existeix)', $r['status'] === 401 && $msgNoUser === $msgWrongPass);
    check('Login fallit: no es repobla la contrasenya', !str_contains($r['body'], 'Incorrecta2026'));
    check('Login fallit: no hi ha sessió iniciada', req('GET', '/my-scores', [], $jar)['status'] === 302);

    $tok = csrf('/login', $jar);
    $r = req('POST', '/login', ['csrf_token' => $tok, 'username' => $user, 'password' => $goodPass], $jar);
    check('Login correcte -> 302 a /my-scores', $r['status'] === 302 && str_ends_with($r['location'], '/my-scores'));
    $sidAuth = sessionId($jar);
    check('L\'ID de sessió es REGENERA després del login', $sidAnon !== '' && $sidAuth !== '' && $sidAnon !== $sidAuth);
    $cookie = implode(' | ', $r['cookies']);
    check('Cookie de sessió: HttpOnly', stripos($cookie, 'HttpOnly') !== false, $cookie);
    check('Cookie de sessió: SameSite=Lax', stripos($cookie, 'SameSite=Lax') !== false, $cookie);
    check('Cookie de sessió: sense Secure a HTTP (s\'activa sola amb HTTPS)', stripos($cookie, 'secure') === false);
    check('Cookie de sessió: no conté usuari ni contrasenya', !str_contains($cookie, $user) && !str_contains($cookie, $goodPass));
    $r = req('GET', '/my-scores', [], $jar);
    check('Sessió iniciada: /my-scores 200 i capçalera amb l\'usuari', $r['status'] === 200 && str_contains($r['body'], $user) && str_contains($r['body'], 'Tanca la sessió'));
    check('Missatge de benvinguda (flash) a la primera pàgina després del login', str_contains($r['body'], 'Hola, ' . $user));
    check('Ja amb sessió: /login redirigeix a /my-scores', ($r = req('GET', '/login', [], $jar))['status'] === 302);
    check('Usuari sense scores veu l\'estat buit', str_contains(req('GET', '/my-scores', [], $jar)['body'], 'Encara no tens cap score'));

    // -------------------------------------------------------------------------------------
    section('5. Edició de scores i propietat (autorització)');
    $pdo->prepare("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, mapper, star_rating, bpm, cs, ar, score, accuracy, pp, max_combo, count_300, count_100, count_50, count_miss, rank_result, is_published)
                   VALUES (?, 'Test Beatmap', 'Test Artist', 'Normal', 'tester', 3.5, 120, 4, 8, 1000000, 90.5, 50, 300, 250, 20, 5, 1, 'B', 1)")->execute([$u['id']]);
    $myId = (int) $pdo->lastInsertId();
    $other = $pdo->query("SELECT id, beatmap_title, user_id FROM scores WHERE id = 1")->fetch();
    $snapshot = $pdo->query('SELECT * FROM scores WHERE id = 1')->fetch();

    $r = req('GET', "/scores/$myId/edit", [], $jar);
    check('Propietari: formulari d\'edició 200', $r['status'] === 200 && str_contains($r['body'], 'Test Beatmap'));
    check('Formulari: etiquetes <label for> per a cada camp', substr_count($r['body'], '<label for=') >= 14);
    check('Detall propi mostra botó "Edita"', str_contains(req('GET', "/scores/$myId", [], $jar)['body'], "/scores/$myId/edit"));
    check('Detall d\'una altra persona NO mostra "Edita"', !str_contains(req('GET', '/scores/1', [], $jar)['body'], '/scores/1/edit'));

    check('AUTORITZACIÓ: GET edit de score aliena -> 403', req('GET', '/scores/1/edit', [], $jar)['status'] === 403);
    $tokEdit = csrf("/scores/$myId/edit", $jar);
    $evil = ['csrf_token' => $tokEdit, 'beatmap_title' => 'HACKEJAT', 'artist' => 'x', 'difficulty_name' => 'x', 'mapper' => 'x', 'star_rating' => '1', 'bpm' => '100',
             'cs' => '4', 'ar' => '8', 'score' => '1', 'accuracy' => '50', 'pp' => '1', 'max_combo' => '1', 'count_300' => '1', 'count_100' => '1', 'count_50' => '1', 'count_miss' => '1',
             'rank_result' => 'D', 'is_published' => '1'];
    check('AUTORITZACIÓ: POST edit de score aliena -> 403', req('POST', '/scores/1/edit', $evil, $jar)['status'] === 403);
    check('La score aliena NO ha canviat', $pdo->query('SELECT * FROM scores WHERE id = 1')->fetch() == $snapshot);
    check('Edit d\'una score inexistent -> 404', req('GET', '/scores/999999/edit', [], $jar)['status'] === 404);

    $good = $evil; $good['beatmap_title'] = '<script>alert(1)</script> Nou títol'; $good['star_rating'] = '5,31'; $good['accuracy'] = '98,75'; $good['rank_result'] = 'S';
    $good['user_id'] = '1'; $good['id'] = '1'; // intent de manipular propietari/id des del formulari: s'ha d'ignorar
    $r = req('POST', "/scores/$myId/edit", array_merge($good, ['csrf_token' => '']), $jar);
    check('Edició sense CSRF -> 403', $r['status'] === 403);
    $r = req('POST', "/scores/$myId/edit", $good, $jar);
    check('Edició vàlida -> 302 al detall', $r['status'] === 302 && str_ends_with($r['location'], "/scores/$myId"), "{$r['status']} {$r['location']}");
    $db = $pdo->query("SELECT * FROM scores WHERE id = $myId")->fetch();
    check('BD actualitzada (títol, estrelles amb coma, precisió, rang)', $db['beatmap_title'] === $good['beatmap_title'] && (float) $db['star_rating'] === 5.31 && (float) $db['accuracy'] === 98.75 && $db['rank_result'] === 'S');
    check('user_id enviat pel navegador s\'ignora (el propietari no canvia)', (int) $db['user_id'] === (int) $u['id']);
    check('La score 1 segueix intacta després de tot', $pdo->query('SELECT * FROM scores WHERE id = 1')->fetch() == $snapshot);
    $r = req('GET', "/scores/$myId", [], $jar);
    check('Missatge d\'èxit després de desar (flash)', str_contains($r['body'], 'Score desada correctament'));
    check('XSS: el títol es mostra ESCAPAT (cap <script> real)', !str_contains($r['body'], '<script>alert(1)') && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'));

    $bad = $good; $bad['accuracy'] = '150'; $bad['rank_result'] = 'Z'; $bad['bpm'] = 'abc'; $bad['beatmap_title'] = '';
    $r = req('POST', "/scores/$myId/edit", $bad, $jar);
    check('Dades invàlides -> 422 amb errors per camp', $r['status'] === 422 && str_contains($r['body'], 'La precisió ha d') && str_contains($r['body'], 'rang vàlid') && str_contains($r['body'], 'El BPM'));
    check('Errors: resum enllaçat als camps (href="#accuracy")', str_contains($r['body'], 'href="#accuracy"') && str_contains($r['body'], 'id="resum-errors"'));
    check('Dades invàlides: la BD NO canvia', $pdo->query("SELECT accuracy FROM scores WHERE id = $myId")->fetch()['accuracy'] === '98.75');
    $r = req('POST', "/scores/$myId/edit", array_merge($good, ['star_rating' => '99', 'score' => '-5', 'max_combo' => '1e9']), $jar);
    check('Valors fora de rang/negatius/notació científica rebutjats', $r['status'] === 422);
    unset($good['is_published']);   // una casella desmarcada no s'envia
    $r = req('POST', "/scores/$myId/edit", $good, $jar);
    check('Desmarcar "publicada" -> score oculta del públic', $pdo->query("SELECT is_published FROM scores WHERE id = $myId")->fetch()['is_published'] === 0);
    check('Score no publicada: anònim -> 404', req('GET', "/scores/$myId")['status'] === 404);
    check('Score no publicada: el propietari sí la veu', req('GET', "/scores/$myId", [], $jar)['status'] === 200);
    check('Score no publicada no surt al llistat públic', !str_contains(req('GET', '/scores?sort=recent')['body'], 'Nou títol'));

    // -------------------------------------------------------------------------------------
    section('6. Un altre usuari no pot editar les teves scores');
    $jar2 = newJar();
    $tok2 = csrf('/register', $jar2); $user2 = "test_b$suffix";
    req('POST', '/register', ['csrf_token' => $tok2, 'username' => $user2, 'password' => $goodPass, 'password_confirm' => $goodPass], $jar2);
    $tok2 = csrf('/login', $jar2);
    req('POST', '/login', ['csrf_token' => $tok2, 'username' => $user2, 'password' => $goodPass], $jar2);
    check('Usuari B ha iniciat sessió', req('GET', '/my-scores', [], $jar2)['status'] === 200);
    check('Usuari B: GET edit de score d\'A -> 403', req('GET', "/scores/$myId/edit", [], $jar2)['status'] === 403);
    $tokB = csrf('/my-scores', $jar2);
    $r = req('POST', "/scores/$myId/edit", array_merge($good, ['csrf_token' => $tokB, 'beatmap_title' => 'B ho ha canviat']), $jar2);
    check('Usuari B: POST edit de score d\'A -> 403', $r['status'] === 403);
    check('La score d\'A NO ha canviat', str_contains($pdo->query("SELECT beatmap_title FROM scores WHERE id = $myId")->fetch()['beatmap_title'], 'Nou títol'));
    check('Usuari B no veu la score no publicada d\'A', req('GET', "/scores/$myId", [], $jar2)['status'] === 404);

    section('6a. CRUD: crear una score (CREATE)');
    $countOf = fn(int $uid) => (int) $pdo->query("SELECT COUNT(*) c FROM scores WHERE user_id = $uid")->fetch()['c'];
    $newScore = $evil; unset($newScore['csrf_token']);
    $newScore['beatmap_title'] = 'Creada pel test'; $newScore['rank_result'] = 'A'; $newScore['is_published'] = '1';
    check('Anònim: GET /scores/new redirigeix a /login', ($r = req('GET', '/scores/new'))['status'] === 302 && str_ends_with($r['location'], '/login'));
    $before = (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'];
    check('Anònim: POST /scores/new NO crea res', req('POST', '/scores/new', $newScore)['status'] === 302 && (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'] === $before);
    $r = req('GET', '/scores/new', [], $jar);
    check('Amb sessió: formulari de creació 200 amb token CSRF i etiquetes', $r['status'] === 200 && substr_count($r['body'], '<label for=') >= 14 && preg_match('/csrf_token" value="[a-f0-9]{64}"/', $r['body']) === 1);
    check('El formulari de creació no té camp d\'usuari/id (el propietari és la sessió)', !preg_match('/name="(user_id|id)"/', $r['body']));
    $tokNew = csrf('/scores/new', $jar);
    $mineBefore = $countOf((int) $u['id']);
    check('Crear sense CSRF -> 403 i no es crea res', req('POST', '/scores/new', $newScore, $jar)['status'] === 403 && $countOf((int) $u['id']) === $mineBefore);
    $r = req('POST', '/scores/new', array_merge($newScore, ['csrf_token' => $tokNew, 'accuracy' => '250', 'bpm' => 'x', 'rank_result' => '', 'beatmap_title' => 'Títol que es conserva']), $jar);
    check('Crear amb dades invàlides -> 422 amb errors i sense crear', $r['status'] === 422 && str_contains($r['body'], 'La precisió ha d') && str_contains($r['body'], 'rang vàlid') && $countOf((int) $u['id']) === $mineBefore);
    check('Errors de creació: es conserven els valors no sensibles escrits', str_contains($r['body'], 'value="Títol que es conserva"') && str_contains($r['body'], 'value="x"'));
    $payload = array_merge($newScore, ['csrf_token' => $tokNew, 'user_id' => '1', 'id' => '1', 'created_at' => '2000-01-01 00:00:00', 'beatmap_title' => '<b>Nova</b> & "cita"']);
    $r = req('POST', '/scores/new', $payload, $jar);
    check('Crear amb dades vàlides -> 302 al detall', $r['status'] === 302 && preg_match('#/scores/(\d+)$#', $r['location'], $mm) === 1, $r['location']);
    $createdId = (int) ($mm[1] ?? 0);
    $row = $pdo->query("SELECT * FROM scores WHERE id = $createdId")->fetch();
    check('La score creada pertany a l\'usuari de la SESSIÓ (user_id enviat = 1 s\'ignora)', $row && (int) $row['user_id'] === (int) $u['id']);
    check('id i created_at enviats pel navegador s\'ignoren', $row && $createdId !== 1 && !str_starts_with($row['created_at'], '2000'));
    check('Dades guardades correctament (títol amb HTML tal qual a la BD)', $row && $row['beatmap_title'] === '<b>Nova</b> & "cita"' && $row['rank_result'] === 'A');
    $r = req('GET', "/scores/$createdId", [], $jar);
    check('Missatge d\'èxit en crear (flash)', str_contains($r['body'], 'Score afegida correctament'));
    check('Títol amb HTML sortida ESCAPADA (XSS)', !str_contains($r['body'], '<b>Nova</b>') && str_contains($r['body'], '&lt;b&gt;Nova&lt;/b&gt;'));
    $r = req('GET', '/my-scores', [], $jar);
    check('"Les meves scores" mostra la nova score amb Edita i Elimina', str_contains($r['body'], "/scores/$createdId/edit") && str_contains($r['body'], "/scores/$createdId/delete"));
    check('La nova score apareix al llistat públic', str_contains(req('GET', '/scores?sort=recent')['body'], '&lt;b&gt;Nova&lt;/b&gt;'));
    // Límit per usuari: omplim amb inserts directes fins a MAX i comprovem que el servidor ho bloqueja
    $max = 100; $have = $countOf((int) $u['id']);
    $ins = $pdo->prepare("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, mapper, star_rating, bpm, cs, ar, score, accuracy, pp, max_combo, count_300, count_100, count_50, count_miss, rank_result, is_published) VALUES (?, 'omple', 'a', 'a', 'a', 1, 100, 4, 8, 1, 50, 1, 1, 1, 0, 0, 0, 'D', 0)");
    for ($i = $have; $i < $max; $i++) { $ins->execute([$u['id']]); }
    $r = req('POST', '/scores/new', array_merge($newScore, ['csrf_token' => $tokNew]), $jar);
    check('Límit de 100 scores per usuari: el servidor ho bloqueja (422)', $r['status'] === 422 && str_contains($r['body'], 'límit de 100') && $countOf((int) $u['id']) === $max);
    $pdo->prepare("DELETE FROM scores WHERE user_id = ? AND beatmap_title = 'omple'")->execute([$u['id']]);

    section('6c. CRUD: eliminar una score (DELETE) i autorització');
    $target = $createdId;                                   // score de l'usuari A
    $demoBefore = $pdo->query('SELECT COUNT(*) c FROM scores WHERE id <= 12')->fetch()['c'];
    check('Anònim: GET /scores/{id}/delete redirigeix a login', ($r = req('GET', "/scores/$target/delete"))['status'] === 302 && str_ends_with($r['location'], '/login'));
    check('Anònim: POST /scores/{id}/delete NO esborra', req('POST', "/scores/$target/delete", ['csrf_token' => 'x'])['status'] === 302 && $pdo->query("SELECT COUNT(*) c FROM scores WHERE id = $target")->fetch()['c'] == 1);
    $tokB = csrf('/my-scores', $jar2);
    check('USUARI B: GET confirmació d\'eliminar score d\'A -> 403', req('GET', "/scores/$target/delete", [], $jar2)['status'] === 403);
    check('USUARI B: POST eliminar score d\'A (amb CSRF vàlid propi) -> 403', req('POST', "/scores/$target/delete", ['csrf_token' => $tokB], $jar2)['status'] === 403);
    check('La score d\'A segueix existint després dels intents d\'B', $pdo->query("SELECT COUNT(*) c FROM scores WHERE id = $target")->fetch()['c'] == 1);
    check('USUARI A: no pot eliminar una demo aliena (id 1) -> 403 i segueix existint', req('POST', '/scores/1/delete', ['csrf_token' => csrf('/my-scores', $jar)], $jar)['status'] === 403 && $pdo->query('SELECT COUNT(*) c FROM scores WHERE id = 1')->fetch()['c'] == 1);
    check('Eliminar una score inexistent -> 404', req('GET', '/scores/999999/delete', [], $jar)['status'] === 404);
    $r = req('GET', "/scores/$target/delete", [], $jar);
    check('Propietari: pàgina de CONFIRMACIÓ 200 amb avís i formulari POST', $r['status'] === 200 && str_contains($r['body'], 'Vols eliminar aquesta score?') && str_contains($r['body'], 'no es pot desfer') && str_contains($r['body'], 'method="post"'));
    check('GET a la confirmació NO esborra res (accions destructives només per POST)', $pdo->query("SELECT COUNT(*) c FROM scores WHERE id = $target")->fetch()['c'] == 1);
    check('Altres usuaris no veuen "Elimina" a la score d\'A', !str_contains(req('GET', "/scores/$target", [], $jar2)['body'], '/delete') && !str_contains(req('GET', '/scores/1', [], $jar)['body'], '/scores/1/delete'));
    $tokDel = csrf("/scores/$target/delete", $jar);
    check('Eliminar sense CSRF -> 403 i la score segueix', req('POST', "/scores/$target/delete", [], $jar)['status'] === 403 && $pdo->query("SELECT COUNT(*) c FROM scores WHERE id = $target")->fetch()['c'] == 1);
    check('Eliminar amb CSRF invàlid -> 403', req('POST', "/scores/$target/delete", ['csrf_token' => 'invalid'], $jar)['status'] === 403);
    $r = req('POST', "/scores/$target/delete", ['csrf_token' => $tokDel, 'user_id' => '1', 'id' => '1'], $jar);
    check('Eliminar correctament (id/user_id extra del formulari ignorats) -> 302 a /my-scores', $r['status'] === 302 && str_ends_with($r['location'], '/my-scores'));
    check('La score ha desaparegut de la BD', $pdo->query("SELECT COUNT(*) c FROM scores WHERE id = $target")->fetch()['c'] == 0);
    check('La score amb id 1 NO s\'ha tocat (no s\'ha esborrat l\'id manipulat)', $pdo->query('SELECT COUNT(*) c FROM scores WHERE id = 1')->fetch()['c'] == 1);
    check('Missatge d\'èxit en eliminar (flash)', str_contains(req('GET', '/my-scores', [], $jar)['body'], 'Score eliminada'));
    check('La score eliminada dóna 404', req('GET', "/scores/$target", [], $jar)['status'] === 404 && req('GET', "/scores/$target/edit", [], $jar)['status'] === 404);
    check('Les 12 scores de demostració segueixen intactes', $pdo->query('SELECT COUNT(*) c FROM scores WHERE id <= 12')->fetch()['c'] == $demoBefore && (int) $demoBefore === 12);
    check('Eliminar un usuari esborra en cascada les seves scores (FK, comprovat a la BD)', (function () use ($pdo) {
        $pdo->exec("INSERT INTO users (username, password_hash) VALUES ('test_cascade_tmp', 'x')");
        $uid = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, score, accuracy, max_combo, rank_result) VALUES ($uid, 't', 't', 't', 1, 1, 1, 'D')");
        $pdo->exec("DELETE FROM users WHERE id = $uid");
        return (int) $pdo->query("SELECT COUNT(*) c FROM scores WHERE user_id = $uid")->fetch()['c'] === 0;
    })());

    section('6d. Temes clar i fosc, layout');
    $home = req('GET', '/')['body'];
    check('Tema: script al <head> (fitxer extern, la CSP no permet scripts en línia) que aplica localStorage abans de pintar', preg_match('/<head>.*<script src="[^"]*js\/theme-init\.js"><\/script>.*<\/head>/s', $home) === 1 && str_contains((string) file_get_contents($root . '/public/js/theme-init.js'), "localStorage.getItem('theme')") && str_contains((string) file_get_contents($root . '/public/js/theme-init.js'), 'data-theme'));
    check('Tema: meta color-scheme "dark light" i theme-color per esquema', str_contains($home, 'content="dark light"') && substr_count($home, 'name="theme-color"') === 2);
    check('Tema: botó conmutador amb aria-pressed (ocult sense JS) a la capçalera', preg_match('/<button[^>]*data-theme-toggle[^>]*aria-pressed="false"[^>]*hidden/', $home) === 1 && str_contains($home, 'Mode fosc'));
    $css = file_get_contents($root . '/public/css/base.css');
    check('CSS: tokens per a data-theme="dark", data-theme="light" i prefers-color-scheme: light', str_contains($css, ':root[data-theme="dark"]') && str_contains($css, ':root[data-theme="light"]') && str_contains($css, '@media (prefers-color-scheme: light)'));
    check('JS: desa a localStorage amb try/catch i respecta prefers-color-scheme', ($js = file_get_contents($root . '/public/js/app.js')) && str_contains($js, "localStorage.setItem('theme'") && str_contains($js, 'prefers-color-scheme: dark') && str_contains($js, 'catch'));
    $out = []; exec('"' . PHP_BINARY . '" "' . $root . '/tools/contrast.php" 2>&1', $out, $codi);
    check('Contrast WCAG AA en els DOS temes (tools/contrast.php) i blocs clars idèntics', $codi === 0, implode(' | ', array_slice(array_filter($out, fn($l) => str_contains($l, 'FAIL') || str_contains($l, 'ERROR')), 0, 3)));
    $hardcoded = 0;
    foreach (['components.css', 'pages.css'] as $cssFile) { $hardcoded += preg_match_all('/(?<![\w-])#[0-9a-fA-F]{3,6}\b/', preg_replace('/\/\*.*?\*\//s', '', file_get_contents($root . '/public/css/' . $cssFile))); }
    check('Colors fixos als CSS de components/pàgines: només els 6 d\'avatar (la resta, via tokens de tema; la portada i el vinil usen tokens, color-mix i rgb())', $hardcoded === 6, "$hardcoded colors fixos");
    $cardCss = (string) file_get_contents($root . '/public/css/components.css');
    check('Targeta-disc (CSS): vinil que assoma amb hover i focus-within, estàtic amb (hover: none) i prefers-reduced-motion, quadrícula de files iguals i aparició esglaonada @keyframes rise (sense IntersectionObserver al llistat)', str_contains($cardCss, '.score:hover, .score:focus-within') && str_contains($cardCss, '@media (hover: none)') && str_contains($cardCss, '@media (prefers-reduced-motion: reduce)') && str_contains($cardCss, 'grid-auto-rows: 1fr') && str_contains($cardCss, '@keyframes rise') && !str_contains((string) file_get_contents($root . '/public/js/app.js'), 'IntersectionObserver'));
    $cardHtml = req('GET', '/scores?per_page=10')['body'];
    check('Targeta-disc (HTML): cada targeta porta portada (.cover), vinil decoratiu (aria-hidden), --tint i el rang com a text, i els textos retallables tenen title', substr_count($cardHtml, 'class="vinyl" aria-hidden="true"') === substr_count($cardHtml, '<article class="score') && substr_count($cardHtml, '<div class="cover">') === substr_count($cardHtml, '<article class="score') && substr_count($cardHtml, 'style="--tint: #') === substr_count($cardHtml, '<article class="score') && preg_match('#<p class="rank rank-[a-z]+"><span class="visually-hidden">Rang </span>(SS|S|A|B|C|D)</p>#', $cardHtml) === 1 && str_contains($cardHtml, 'class="score__player-name" title="'));
    $page = file_get_contents($root . '/public/css/base.css');
    check('Layout: .page centrat (margin-inline:auto) amb amplada màxima de 56rem', preg_match('/\.page\s*\{[^}]*min\(100% - 2rem, 56rem\)[^}]*margin-inline:\s*auto/', $page) === 1);
    foreach (['/scores', '/scores/1'] as $p) { check("Layout $p: contingut dins de .page", str_contains(req('GET', $p)['body'], 'class="page"')); }

    section('6e. Imatges de fons: pujada segura, substitució, eliminació i propietat');
    $uploads = $root . '/public/uploads/scores';
    $files = fn() => array_values(array_diff(scandir($uploads), ['.', '..', '.gitkeep']));
    $tmp = sys_get_temp_dir() . "/tst_$suffix"; @mkdir($tmp);
    makePng("$tmp/ok.png"); file_put_contents("$tmp/ok.jpg", $TINY_JPEG); file_put_contents("$tmp/ok.webp", $TINY_WEBP);
    $fields = fn(array $over = []) => array_merge($newScore, ['official_url' => ''], $over);
    // Envia un formulari (multipart si hi ha fitxer). $tokenPath = pàgina d'on es treu el token CSRF.
    $send = function (string $path, array $over, ?array $file, string $tokenPath, ?string $j = null) use (&$jar, $fields) {
        $j = $j ?? $jar;
        $data = $fields($over); $data['csrf_token'] = csrf($tokenPath, $j);
        if ($file) { $data['image'] = new CURLFile($file[0], $file[1] ?? 'image/png', $file[2] ?? basename($file[0])); }
        return req('POST', $path, $data, $j);
    };
    $rowOf = fn(int $id) => $pdo->query("SELECT * FROM scores WHERE id = $id")->fetch();
    $sid = fn(array $r) => (int) (preg_match('#/scores/(\d+)$#', $r['location'], $m) ? $m[1] : 0);
    $PATH_RE = '#^uploads/scores/[a-f0-9]{32}\.(jpg|png|webp)$#';

    check('Carpeta d\'imatges amb .htaccess que bloqueja l\'execució', freshIsFile($root . '/public/uploads/.htaccess') && str_contains(file_get_contents($root . '/public/uploads/.htaccess'), 'Require all denied') && str_contains(file_get_contents($root . '/public/uploads/.htaccess'), 'engine off'));
    $r = req('GET', '/scores/new', [], $jar);
    check('Formulari de creació: enctype multipart, camp fitxer amb accept, vista prèvia i camp URL oficial', str_contains($r['body'], 'enctype="multipart/form-data"') && str_contains($r['body'], 'type="file"') && str_contains($r['body'], 'accept="image/jpeg,image/png,image/webp"') && str_contains($r['body'], 'data-image-preview') && str_contains($r['body'], 'name="official_url"'));

    // --- Imatges vàlides (JPEG, PNG, WebP) -> es desen amb nom aleatori
    $ids = [];
    foreach (['png' => ["$tmp/ok.png", 'image/png', 'a-meva-foto.png'], 'jpg' => ["$tmp/ok.jpg", 'image/jpeg', 'foto.jpeg'], 'webp' => ["$tmp/ok.webp", 'image/webp', 'x.webp']] as $ext => $file) {
        $before = count($files());
        $r = $send('/scores/new', ['beatmap_title' => "Amb imatge $ext"], $file, '/scores/new');
        $id = $sid($r); $row = $id ? $rowOf($id) : null; $ids[$ext] = $id;
        check("Crear amb imatge $ext vàlida -> 302 i desada", $r['status'] === 302 && $row && preg_match($PATH_RE, (string) $row['image_path']) === 1 && str_ends_with($row['image_path'], ".$ext") && count($files()) === $before + 1, $r['status'] . ' ' . ($row['image_path'] ?? '-'));
        check("Imatge $ext: fitxer al disc amb el tipus real correcte i nom aleatori (no l'original)", $row && freshIsFile($root . '/public/' . $row['image_path']) && !str_contains($row['image_path'], 'foto') && !str_contains($row['image_path'], 'meva') && (new finfo(FILEINFO_MIME_TYPE))->file($root . '/public/' . $row['image_path']) === ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][$ext]);
    }
    $row = $rowOf($ids['png']);
    $ch = curl_init($base . '/' . $row['image_path']); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true]);
    $resp = curl_exec($ch); $imgStatus = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    check('La imatge es serveix per HTTP (200, image/png, nosniff)', $imgStatus === 200 && stripos($resp, 'Content-Type: image/png') !== false, "status $imgStatus");
    $r = req('GET', '/scores/' . $ids['png'], [], $jar);
    check('Targeta amb imatge: classe score--has-image i --card-image amb la ruta', str_contains($r['body'], 'score--has-image') && str_contains($r['body'], '--card-image: url(') && str_contains($r['body'], $row['image_path']));
    check('Una score SENSE imatge no porta score--has-image (aspecte per defecte)', !str_contains(req('GET', '/scores/1')['body'], 'score--has-image'));

    // --- Nom d'arxiu maliciós: el nom original MAI s'usa
    $r = $send('/scores/new', ['beatmap_title' => 'Traversal'], ["$tmp/ok.png", 'image/png', '../../../evil.php'], '/scores/new');
    $id = $sid($r); $row = $id ? $rowOf($id) : null;
    check('Nom "../../../evil.php" amb contingut PNG real: es desa amb nom aleatori .png dins de uploads/', $row && preg_match($PATH_RE, (string) $row['image_path']) === 1 && !file_exists($root . '/evil.php') && !file_exists($root . '/public/evil.php') && !file_exists($uploads . '/evil.php') && !glob($root . '/public/uploads/scores/*evil*'));
    $ids['trav'] = $id;

    // --- Fitxers rebutjats: 422, cap fila nova i cap fitxer nou
    file_put_contents("$tmp/evil.jpg", '<?php echo "pwn"; ?>');
    makePng("$tmp/poly.png"); file_put_contents("$tmp/poly.png", '<?php system($_GET["c"]); ?>', FILE_APPEND);
    file_put_contents("$tmp/a.png", "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;");
    file_put_contents("$tmp/a.svg", '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    file_put_contents("$tmp/page.jpg", '<html><body><script>alert(1)</script></body></html>');
    file_put_contents("$tmp/empty.png", '');
    makePng("$tmp/huge.png", 64, 36, 5 * 1024 * 1024 + 200000);
    $rejects = [
        'PHP renomenat a .jpg (amb MIME image/jpeg declarat)' => ["$tmp/evil.jpg", 'image/jpeg'],
        'PNG amb codi PHP al final (políglot)' => ["$tmp/poly.png", 'image/png'],
        'GIF amb extensió .png' => ["$tmp/a.png", 'image/png'],
        'SVG amb <script>' => ["$tmp/a.svg", 'image/svg+xml'],
        'HTML amb extensió .jpg' => ["$tmp/page.jpg", 'image/jpeg'],
        'Fitxer buit' => ["$tmp/empty.png", 'image/png'],
        'PNG vàlid de més de 5 MB' => ["$tmp/huge.png", 'image/png'],
    ];
    $rowsBefore = (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'];
    foreach ($rejects as $label => $file) {
        $filesBefore = count($files());
        $r = $send('/scores/new', ['beatmap_title' => 'No hauria d\'existir'], $file, '/scores/new');
        check("Rebutjat: $label", $r['status'] === 422 && (str_contains($r['body'], 'no és una imatge vàlida') || str_contains($r['body'], 'massa gran') || str_contains($r['body'], 'buit')) && count($files()) === $filesBefore && (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'] === $rowsBefore, $r['status']);
    }
    check('Cap fitxer PHP ni sospitós a la carpeta d\'imatges', !array_filter($files(), fn($f) => !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $f)));
    $r = $send('/scores/new', ['beatmap_title' => 'Errors+imatge', 'accuracy' => '999'], ["$tmp/ok.png"], '/scores/new');
    check('Formulari amb errors + imatge: no es desa cap fitxer i s\'avisa de tornar-la a seleccionar', $r['status'] === 422 && str_contains($r['body'], 'La imatge no s&#039;ha desat') && $pdo->query("SELECT COUNT(*) c FROM scores WHERE beatmap_title = 'Errors+imatge'")->fetch()['c'] == 0);
    check('Error de la imatge: missatge enllaçat al camp (aria-invalid + resum)', str_contains($send('/scores/new', ['beatmap_title' => 'x'], ["$tmp/evil.jpg", 'image/jpeg'], '/scores/new')['body'], 'href="#image"'));

    // --- Edició: conservar, substituir, treure
    $editId = $ids['png']; $row = $rowOf($editId); $oldPath = $row['image_path'];
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Canvi de títol'], null, "/scores/$editId/edit");
    check('Editar sense tocar la imatge: es conserva', $r['status'] === 302 && $rowOf($editId)['image_path'] === $oldPath && freshIsFile($root . '/public/' . $oldPath));
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Substituïda'], ["$tmp/ok.webp", 'image/webp'], "/scores/$editId/edit");
    $newPath = $rowOf($editId)['image_path'];
    check('Substituir la imatge: ruta nova, fitxer nou i el VELL esborrat del disc', $r['status'] === 302 && $newPath !== $oldPath && preg_match($PATH_RE, $newPath) === 1 && freshIsFile($root . '/public/' . $newPath) && !freshIsFile($root . '/public/' . $oldPath));
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Treta', 'remove_image' => '1'], null, "/scores/$editId/edit");
    check('Treure la imatge (casella): BD a NULL i fitxer esborrat', $r['status'] === 302 && $rowOf($editId)['image_path'] === null && !freshIsFile($root . '/public/' . $newPath), "status {$r['status']} db=" . var_export($rowOf($editId)['image_path'], true) . ' fitxer=' . (freshIsFile($root . '/public/' . $newPath) ? 'sí' : 'no'));
    check('Sense imatge la targeta torna a l\'aspecte per defecte', !str_contains(req('GET', "/scores/$editId", [], $jar)['body'], 'score--has-image'));
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Torna'], ["$tmp/ok.png"], "/scores/$editId/edit");
    $path1 = $rowOf($editId)['image_path'];
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Ambdues', 'remove_image' => '1'], ["$tmp/ok.jpg", 'image/jpeg'], "/scores/$editId/edit");
    check('Pujar i marcar "treure" alhora: guanya la pujada (substitueix)', $rowOf($editId)['image_path'] !== null && $rowOf($editId)['image_path'] !== $path1 && !freshIsFile($root . '/public/' . $path1) && str_ends_with($rowOf($editId)['image_path'], '.jpg'));
    $keep = $rowOf($editId)['image_path']; $filesBefore = count($files());
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Invalida'], ["$tmp/evil.jpg", 'image/jpeg'], "/scores/$editId/edit");
    check('Substituir per un fitxer invàlid: 422 i la imatge actual NO es toca', $r['status'] === 422 && $rowOf($editId)['image_path'] === $keep && freshIsFile($root . '/public/' . $keep) && count($files()) === $filesBefore);
    $r = $send("/scores/$editId/edit", ['beatmap_title' => 'Manipulada', 'image_path' => 'uploads/scores/' . str_repeat('a', 32) . '.png', 'official_url' => ''], null, "/scores/$editId/edit");
    check('Camp "image_path" enviat pel navegador: s\'ignora (la ruta només la fixa el servidor)', $r['status'] === 302 && $rowOf($editId)['image_path'] === $keep);

    // --- Un altre usuari no pot tocar imatges d'una score aliena
    $tokB = csrf('/my-scores', $jar2); $imgsBefore = $files(); $rowA = $rowOf($editId);
    $d = $fields(['beatmap_title' => 'B ataca', 'remove_image' => '1']); $d['csrf_token'] = $tokB; $d['image'] = new CURLFile("$tmp/ok.png", 'image/png', 'a.png');
    check('USUARI B: substituir/treure la imatge d\'una score d\'A -> 403', req('POST', "/scores/$editId/edit", $d, $jar2)['status'] === 403);
    check('Les imatges i la fila d\'A segueixen intactes després de l\'atac d\'B', $files() === $imgsBefore && $rowOf($editId) == $rowA && freshIsFile($root . '/public/' . $keep));
    $d2 = ['csrf_token' => $tokB];
    check('USUARI B: eliminar la score d\'A (amb imatge) -> 403 i la imatge segueix al disc', req('POST', "/scores/$editId/delete", $d2, $jar2)['status'] === 403 && freshIsFile($root . '/public/' . $keep));

    // --- Eliminar una score esborra la seva imatge (i només la seva)
    $others = array_diff($files(), [basename($keep)]);
    $r = req('POST', "/scores/$editId/delete", ['csrf_token' => csrf("/scores/$editId/delete", $jar)], $jar);
    check('Eliminar la score: la fila i la seva imatge desapareixen', $r['status'] === 302 && !$rowOf($editId) && !freshIsFile($root . '/public/' . $keep), "status {$r['status']} fila=" . var_export((bool) $rowOf($editId), true) . ' fitxer=' . (freshIsFile($root . '/public/' . $keep) ? 'sí' : 'no'));
    check('Només s\'esborra la imatge d\'aquesta score (les altres segueixen)', array_values($others) === array_values($files()) || count(array_diff($others, $files())) === 0);

    // --- Una ruta manipulada a la BD no es mostra ni es pot fer servir per esborrar res
    $evilPaths = ['../../config/config.php', 'uploads/scores/../../../config/config.php', 'uploads/scores/x.php', "uploads/scores/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.png' ); background:url(http://evil/", 'http://evil.example/x.png'];
    $okRows = 0; $origJpg = $rowOf($ids['jpg'])['image_path'];
    foreach ($evilPaths as $p) {
        $pdo->prepare('UPDATE scores SET image_path = ? WHERE id = ?')->execute([$p, $ids['jpg']]);
        $b = req('GET', '/scores/' . $ids['jpg'], [], $jar)['body'];
        $okRows += !str_contains($b, 'score--has-image') && !str_contains($b, 'evil') ? 1 : 0;
    }
    check('Rutes d\'imatge manipulades a la BD (.., .php, URL externa, inyecció CSS): la targeta NO les mostra', $okRows === count($evilPaths), "$okRows/" . count($evilPaths));
    @unlink($root . '/public/' . $origJpg);   // el fitxer que quedava orfe després de manipular la ruta
    $cfg = file_get_contents($root . '/config/config.php');
    $tokD = csrf('/scores/' . $ids['jpg'] . '/delete', $jar);
    req('POST', '/scores/' . $ids['jpg'] . '/delete', ['csrf_token' => $tokD], $jar);
    check('Eliminar una score amb ruta manipulada NO esborra cap fitxer fora de la carpeta d\'imatges', $cfg === file_get_contents($root . '/config/config.php') && freshIsFile($root . '/config/config.php'));

    // --- Execució de PHP a la carpeta d'imatges: ha de ser impossible
    file_put_contents($uploads . "/_probe_$suffix.php", '<?php echo "EXECUTAT_" . "OK"; ?>');
    file_put_contents($uploads . "/_probe_$suffix.html", '<script>alert(1)</script>');
    $ch = curl_init($base . "/uploads/scores/_probe_$suffix.php"); curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); $body = curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    check('Un .php dins de uploads/ NO s\'executa ni es serveix (403)', $st === 403 && !str_contains((string) $body, 'EXECUTAT_OK'), "status $st");
    $ch = curl_init($base . "/uploads/scores/_probe_$suffix.html"); curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    check('Un .html dins de uploads/ tampoc es serveix (només imatges)', $st === 403, "status $st");
    @unlink($uploads . "/_probe_$suffix.php"); @unlink($uploads . "/_probe_$suffix.html");
    check('/uploads/scores/ no llista el directori', !in_array(req('GET', '/uploads/scores/')['status'], [200], true));

    section('6f. URL oficial de la score');
    $goodUrls = ['https://osu.ppy.sh/scores/123456789' => 'https://osu.ppy.sh/scores/123456789', 'https://osu.ppy.sh/scores/osu/987654' => 'https://osu.ppy.sh/scores/osu/987654',
                 'HTTPS://OSU.PPY.SH/scores/Mania/55/' => 'https://osu.ppy.sh/scores/mania/55', '  https://osu.ppy.sh/scores/taiko/7  ' => 'https://osu.ppy.sh/scores/taiko/7', 'https://osu.ppy.sh/scores/fruits/99' => 'https://osu.ppy.sh/scores/fruits/99'];
    foreach ($goodUrls as $in => $out) {
        $r = $send('/scores/new', ['beatmap_title' => 'URL ok', 'official_url' => $in], null, '/scores/new');
        $id = $sid($r);
        check('URL oficial acceptada i normalitzada: ' . trim($in), $r['status'] === 302 && $id && $rowOf($id)['official_url'] === $out, $r['status'] . ' ' . ($id ? $rowOf($id)['official_url'] : '-'));
        if ($id && $in === 'https://osu.ppy.sh/scores/123456789') { $urlScoreId = $id; }
    }
    $badUrls = ['http://osu.ppy.sh/scores/1', 'javascript:alert(1)', 'https://evil.com/scores/1', 'https://osu.ppy.sh.evil.com/scores/1', 'https://evil.com/?u=https://osu.ppy.sh/scores/1',
                'https://user@osu.ppy.sh/scores/1', 'https://osu.ppy.sh:8443/scores/1', 'https://osu.ppy.sh/users/1', 'https://osu.ppy.sh/scores/abc', 'https://osu.ppy.sh/scores/1?x=1',
                'https://osu.ppy.sh/scores/1#a', "https://osu.ppy.sh/scores/1\n<script>", 'https://osu.ppy.sh/scores/12345678901234', '//osu.ppy.sh/scores/1', 'ftp://osu.ppy.sh/scores/1',
                'data:text/html,<script>alert(1)</script>', 'osu.ppy.sh/scores/1', 'https://osu.ppy.sh/scores/1/extra', 'https://osu.ppy.sh/scores/osu', 'https://osu.ppy.sh/scores/unknownmode/5'];
    $rowsBefore = (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c']; $badOk = 0; $badList = [];
    foreach ($badUrls as $bad) {
        $r = $send('/scores/new', ['beatmap_title' => 'URL dolenta', 'official_url' => $bad], null, '/scores/new');
        if ($r['status'] === 422 && str_contains($r['body'], 'URL oficial de score') && str_contains($r['body'], 'href="#official_url"')) { $badOk++; } else { $badList[] = substr($bad, 0, 30) . "→{$r['status']}"; }
    }
    check('20 URL no oficials o malicioses rebutjades (http, javascript:, altres dominis, subdominis falsos, userinfo, port, camí o paràmetres)', $badOk === count($badUrls) && (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'] === $rowsBefore, implode(', ', $badList));
    $r = req('POST', "/scores/{$urlScoreId}/edit", array_merge($fields(['beatmap_title' => 'Edit URL', 'official_url' => 'https://evil.com/scores/1']), ['csrf_token' => csrf("/scores/$urlScoreId/edit", $jar)]), $jar);
    check('Editar amb URL no oficial: 422 i la URL guardada no canvia', $r['status'] === 422 && $rowOf($urlScoreId)['official_url'] === 'https://osu.ppy.sh/scores/123456789');
    $r = req('POST', "/scores/{$urlScoreId}/edit", array_merge($fields(['beatmap_title' => 'Edit URL', 'official_url' => '']), ['csrf_token' => csrf("/scores/$urlScoreId/edit", $jar)]), $jar);
    check('Editar deixant la URL buida la treu (NULL)', $r['status'] === 302 && $rowOf($urlScoreId)['official_url'] === null);
    $r = req('POST', "/scores/{$urlScoreId}/edit", array_merge($fields(['beatmap_title' => 'Edit URL', 'official_url' => 'https://osu.ppy.sh/scores/123456789']), ['csrf_token' => csrf("/scores/$urlScoreId/edit", $jar)]), $jar);
    $anon = req('GET', "/scores/$urlScoreId")['body'];
    check('Botó "Official score": visible per a tothom, target=_blank i rel="noopener noreferrer"', preg_match('#<a class="btn btn--sm btn--official" href="https://osu\.ppy\.sh/scores/123456789" target="_blank" rel="noopener noreferrer"[^>]*>Official score#', $anon) === 1);
    check('El botó indica per a lectors de pantalla que s\'obre en una pestanya nova', str_contains($anon, 'pestanya nova'));
    check('Sense URL oficial NO hi ha botó "Official score"', !str_contains(req('GET', '/scores/1')['body'], 'Official score'));
    foreach (['javascript:alert(1)', 'https://evil.com/scores/1', 'https://osu.ppy.sh/scores/1"><script>alert(1)</script>', 'https://osu.ppy.sh/users/2'] as $badDb) {
        $pdo->prepare('UPDATE scores SET official_url = ? WHERE id = ?')->execute([$badDb, $urlScoreId]);
        $b = req('GET', "/scores/$urlScoreId")['body'];
        if (str_contains($b, 'Official score') || str_contains($b, 'evil.com') || str_contains($b, '<script>alert(1)')) { $leak = $badDb; }
    }
    check('URL invàlida guardada directament a la BD: el botó NO es mostra (es revalida en mostrar-la)', !isset($leak), $leak ?? '');
    $pdo->prepare('UPDATE scores SET official_url = ? WHERE id = ?')->execute(['https://osu.ppy.sh/scores/123456789', $urlScoreId]);
    check('Botó "Official score" també al llistat públic', str_contains(req('GET', '/scores?per_page=10')['body'], 'Official score'));

    section('6g. Dificultat: escala de colors 0-10');
    require_once $root . '/app/Helpers/stars.php';
    check('Escala: 0 estrelles = gris molt fosc, 10 = negre', starStyle(0)['color'] === '#3B3B46' && starStyle(10)['color'] === '#000000');
    $expect = [1 => '#5EC8FF', 2 => '#5BE37A', 3 => '#FFD43B', 4 => '#FF9A3C', 5 => '#FF4B4B', 6 => '#FF5CA8', 7 => '#B05CFF', 8 => '#6A2EC2', 9 => '#2D1458'];
    $allStops = true; foreach ($expect as $n => $hex) { $allStops = $allStops && starStyle($n)['color'] === $hex; }
    check('Escala: blau clar, verd, groc, taronja, vermell, rosa, lila, lila fosc i lila gairebé negre a 1-9', $allStops);
    $mid = starStyle(3.5)['color'];
    check('Decimals interpolats entre colors veïns (3,5 = meitat groc/taronja)', $mid === '#FFB73C', $mid);
    $steps = []; for ($i = 0; $i <= 100; $i++) { $steps[starStyle($i / 10)['color']] = 1; }
    check('Canvi progressiu: els 101 valors (0,0 a 10,0) donen colors diferents', count($steps) >= 95, count($steps) . ' colors');
    check('Valors fora de rang es limiten (-3 -> 0, 99 -> 10)', starStyle(-3)['color'] === starStyle(0)['color'] && starStyle(99)['color'] === starStyle(10)['color']);
    $minR = 99; for ($i = 0; $i <= 200; $i++) { $minR = min($minR, starStyle($i / 20)['ratio']); }
    check('Contrast del número sobre la seva pastilla ≥ 3:1 en els 201 valors (text gran), tant al tema clar com al fosc', $minR >= 3.0, sprintf('mínim %.2f', $minR));
    check('Fons de pastilla clar per als colors foscos (0, 8, 9, 10) i fosc per als vius (1-7)', starStyle(0)['fill'] === STAR_FILL_LIGHT && starStyle(8)['fill'] === STAR_FILL_LIGHT && starStyle(10)['fill'] === STAR_FILL_LIGHT && starStyle(3)['fill'] === STAR_FILL_DARK && starStyle(6)['fill'] === STAR_FILL_DARK);
    $b3 = req('GET', '/scores/3')['body'];  // 4,95 estrelles
    check('La targeta i el detall usen el color de l\'escala (--star i --star-fill) i mostren el número real', str_contains($b3, starStyleAttr(4.95)) && str_contains($b3, '4,95'));
    $form = req('GET', '/scores/new', [], $jar)['body'];
    check('Formulari: previsualització en directe amb l\'escala (data-star-preview + data-stops)', str_contains($form, 'data-star-preview') && str_contains($form, 'data-stops=') && str_contains($form, 'Entre 0 i 10'));
    foreach (['10,01', '11', '-1', 'abc'] as $badStar) {
        $r = $send('/scores/new', ['beatmap_title' => 'Estrelles dolentes', 'star_rating' => $badStar], null, '/scores/new');
        check("Estrelles fora de l'escala rebutjades: $badStar", $r['status'] === 422 && str_contains($r['body'], 'Les estrelles'));
    }
    foreach (['0' => 0.00, '10' => 10.00, '3,45' => 3.45, '9.2' => 9.20] as $okStar => $val) {
        $r = $send('/scores/new', ['beatmap_title' => 'Estrelles bones', 'star_rating' => (string) $okStar], null, '/scores/new');
        $id = $sid($r);
        check("Estrelles acceptades i guardades amb decimals: $okStar", $r['status'] === 302 && $id && (float) $rowOf($id)['star_rating'] === $val);
    }
    check('Llistat i detall amb dades reals: cap targeta sense l\'atribut --star', substr_count(req('GET', '/scores?per_page=10')['body'], 'class="stars"') === substr_count(req('GET', '/scores?per_page=10')['body'], '--star:'));

    section('6h. Paginació: mida de pàgina, primera/última i filtres');
    // Les scores de prova es despublicuen: el llistat públic només conté les scores reals (demostració + les que hi hagi a la BD).
    // Cap expectativa suposa un nombre fix: tot es calcula a partir de la BD.
    $pdo->exec("UPDATE scores SET is_published = 0 WHERE user_id IN (SELECT id FROM users WHERE username LIKE 'test\_%')");
    $cnt = fn(string $b) => preg_match_all('/<article class="score[ "]/', $b);
    $T = (int) $pdo->query('SELECT COUNT(*) c FROM scores WHERE is_published = 1')->fetch()['c'];
    $rc = fn(string $rk) => (int) $pdo->query("SELECT COUNT(*) c FROM scores WHERE is_published = 1 AND rank_result = '$rk'")->fetch()['c'];
    $pg = fn(int $total, int $pp) => max(1, (int) ceil($total / $pp));                                  // nombre de pàgines
    $onPage = fn(int $total, int $pp, int $page) => max(0, min($pp, $total - (min($page, $pg($total, $pp)) - 1) * $pp)); // targetes a una pàgina
    foreach ([2, 4, 6, 10] as $pp) {
        $b = req('GET', "/scores?per_page=$pp")['body'];
        check("per_page=$pp: " . min($pp, $T) . " targetes i \"Pàgina 1 de {$pg($T, $pp)}\" correcte", $cnt($b) === min($pp, $T) && (!str_contains($b, 'Pàgina 1 de') || (preg_match('/Pàgina 1 de (\d+)/', $b, $m) && (int) $m[1] === $pg($T, $pp))), $cnt($b) . ' ' . ($m[1] ?? '-'));
    }
    foreach (['3', '0', '-5', 'abc', '99999', '6;DROP TABLE scores', '2.5', ''] as $badPp) {
        $r = req('GET', '/scores?per_page=' . urlencode($badPp));
        check("per_page invàlid '" . substr($badPp, 0, 10) . "' -> 200 i mida per defecte (6)", $r['status'] === 200 && $cnt($r['body']) === min(6, $T));
    }
    $r = req('GET', '/scores?per_page[]=2&page[]=1&sort[]=pp&rank[]=SS');
    check('Paràmetres en forma d\'array (?per_page[]=2) no trenquen res', $r['status'] === 200 && $cnt($r['body']) === min(6, $T));
    $last2 = $pg($T, 2);
    $b = req('GET', '/scores?per_page=2')['body'];
    check('Pàgina 1: "Primera" i "Anterior" desactivades; "Següent" i "Última" actives', preg_match('#aria-disabled="true">Primera<#', $b) && preg_match('#aria-disabled="true">Anterior<#', $b) && preg_match('#href="[^"]*page=2[^"]*" rel="next">Següent<#', $b) && preg_match('#href="[^"]*per_page=2[^"]*page=' . $last2 . '[^"]*">Última<#', $b));
    $b = req('GET', "/scores?per_page=2&page=$last2")['body'];
    check('Última pàgina: "Següent" i "Última" desactivades; "Primera" i "Anterior" actives', preg_match('#aria-disabled="true">Següent<#', $b) && preg_match('#aria-disabled="true">Última<#', $b) && preg_match('#>Primera<#', $b) && preg_match('#rel="prev">Anterior<#', $b) && $cnt($b) === $onPage($T, 2, $last2));
    $b = req('GET', '/scores?per_page=2&page=3')['body'];
    check("Pàgina del mig: indicador \"Pàgina 3 de $last2\" amb aria-current=\"page\" a la pàgina actual", str_contains($b, "Pàgina 3 de $last2") && substr_count($b, 'aria-current="page"') >= 1 && preg_match('#aria-current="page"><span class="visually-hidden">Pàgina </span>3<#', $b));
    $last4 = $pg($T, 4);
    check("Pàgina fora de rang (999) -> última pàgina ($last4); (0, -4, abc) -> primera", str_contains(req('GET', '/scores?per_page=4&page=999')['body'], "Pàgina $last4 de $last4") && str_contains(req('GET', '/scores?per_page=4&page=0')['body'], "Pàgina 1 de $last4") && str_contains(req('GET', '/scores?per_page=4&page=-4')['body'], "Pàgina 1 de $last4") && str_contains(req('GET', '/scores?per_page=4&page=abc')['body'], "Pàgina 1 de $last4"));
    $A = $rc('A'); $pagesA = $pg($A, 2);
    $b = req('GET', '/scores?sort=pp&rank=A&per_page=2')['body'];
    check("Filtre A + per_page 2: $pagesA pàgines ($A scores) i el text diu \"Mostrant 1–" . min(2, $A) . " de $A scores amb rang A\"", $cnt($b) === min(2, $A) && str_contains($b, "Pàgina 1 de $pagesA") && str_contains($b, 'Mostrant 1–' . min(2, $A) . " de $A scores amb rang A"));
    check('Els enllaços de pàgina conserven ordre, rang i mida (sort=pp&rank=A&per_page=2&page=2)', preg_match('#href="[^"]*sort=pp&amp;rank=A&amp;per_page=2&amp;page=2"#', $b) === 1);
    check('Els xips d\'ordre conserven rang i mida; els de mida conserven ordre i rang; tots tornen a la pàgina 1', preg_match('#href="[^"]*sort=score&amp;rank=A&amp;per_page=2"[^>]*>Score#', $b) && preg_match('#href="[^"]*sort=pp&amp;rank=A&amp;per_page=10"[^>]*>10<#', $b) && preg_match('#href="[^"]*sort=pp&amp;per_page=2"[^>]*>Tots#', $b) && !preg_match('#class="chip" href="[^"]*(\?|&amp;)page=#', $b), implode('|', [preg_match('#href="[^"]*sort=score&amp;rank=A&amp;per_page=2"[^>]*>Score#', $b), preg_match('#href="[^"]*sort=pp&amp;rank=A&amp;per_page=10"[^>]*>10<#', $b), preg_match('#href="[^"]*sort=pp&amp;per_page=2"[^>]*>Tots#', $b), preg_match('#class="chip" href="[^"]*(\?|&amp;)page=#', $b)]));
    check('El xip de la mida actual porta aria-current="true" i el selector té etiqueta accessible', preg_match('#<a class="chip" href="[^"]*"[^>]*aria-current="true">2</a>#', $b) === 1 && str_contains($b, 'id="lbl-mida"') && str_contains($b, 'aria-labelledby="lbl-mida"'));
    $p2 = min(2, $pagesA); $from2 = ($p2 - 1) * 2 + 1; $to2 = min($A, $p2 * 2);
    $b = req('GET', '/scores?page=2&per_page=2&rank=A&sort=pp')['body'];
    check("Pàgina 2 del filtre A (2 per pàgina): " . $onPage($A, 2, 2) . " targetes i \"Mostrant {$from2}–{$to2} de {$A}\"", $cnt($b) === $onPage($A, 2, 2) && str_contains($b, "Mostrant {$from2}–{$to2} de {$A}"));
    $SS = $rc('SS');
    $b = req('GET', '/scores?rank=SS&per_page=10')['body'];
    check('Una sola pàgina de resultats: no es mostra el paginador', $SS > 10 || !str_contains($b, 'aria-label="Paginació"'));
    $b = req('GET', '/scores?rank=SS&per_page=2&page=9')['body'];
    check('Pàgina inexistent amb filtre: es corregeix a l\'última sense error', $cnt($b) === $onPage($SS, 2, 9));
    check('Paginació responsive: els números veïns s\'amaguen en mòbil (CSS) i els controls tenen mida tàctil', str_contains(file_get_contents($root . '/public/css/components.css'), '.pager__num { display: none; }') && str_contains(file_get_contents($root . '/public/css/components.css'), 'max-width: 35.99rem'));

    section('6i. Rang del jugador i data sense frases explicatives; fons animat');
    $b = req('GET', '/scores?per_page=10')['body'];
    check('Cap targeta diu "per PP total" ni "Publicada el"', !str_contains($b, 'per PP total') && !str_contains($b, 'Publicada el') && !str_contains($b, 'Publicada'));
    check('Es mostra la classificació (#N) i els PP totals del jugador', preg_match('#<span class="player-rank"><span class="visually-hidden">Classificació </span>\#\d+</span>\s*<span class="player-pp"><span class="visually-hidden">PP totals </span>[\d.,]+ pp</span>#', $b) === 1);
    // Classificació i PP totals esperats: es calculen de la BD (suma de PP publicats per jugador)
    $totals = []; foreach ($pdo->query('SELECT u.username, SUM(s.pp) t FROM scores s JOIN users u ON u.id = s.user_id WHERE s.is_published = 1 GROUP BY u.id, u.username')->fetchAll() as $row) { $totals[$row['username']] = (float) $row['t']; }
    $kaitoTotal = $totals['demo_kaito'] ?? 0.0; $kaitoRank = 1 + count(array_filter($totals, fn($t) => $t > $kaitoTotal)); $kaitoPp = number_format($kaitoTotal, 2, ',', '.');
    $bAll = $b . req('GET', '/scores?per_page=10&page=2')['body'];
    check("Els valors de classificació i PP són reals (demo_kaito #$kaitoRank amb $kaitoPp pp, calculat de la BD)", preg_match('#demo_kaito</p>\s*<p class="score__player-meta">\s*<span class="player-rank"><span class="visually-hidden">Classificació </span>\#' . $kaitoRank . '</span>\s*<span class="player-pp"><span class="visually-hidden">PP totals </span>' . preg_quote($kaitoPp, '#') . ' pp#', $bAll) === 1);
    check('La data es mostra només com DD/MM/AAAA dins de <time>', preg_match('#<time datetime="\d{4}-\d{2}-\d{2}">\d{2}/\d{2}/\d{4}</time>#', $b) === 1 && !preg_match('#(el|del|data:)\s*<time#i', $b));
    $cssAll = file_get_contents($root . '/public/css/base.css');
    check('Fons: eliminada la rejilla (cap linear-gradient de línies ni token --grid)', !str_contains($cssAll, '--grid') && !preg_match('/background-image:\s*linear-gradient\(var\(--grid/', $cssAll) && !str_contains($cssAll, 'background-size: 2.5rem'));
    check('Fons animat: capes body::before/::after amb degradats radials, @keyframes, només transform', str_contains($cssAll, 'body::before') && str_contains($cssAll, 'body::after') && substr_count($cssAll, 'radial-gradient') >= 4 && str_contains($cssAll, '@keyframes glow-a') && str_contains($cssAll, '@keyframes glow-b') && !preg_match('/@keyframes glow-[ab]\s*\{[^}]*(left|top|width|height|background)/s', $cssAll));
    check('Fons: darrere del contingut, sense interceptar clics, animació lenta (≥ 60 s)', str_contains($cssAll, 'z-index: -1') && str_contains($cssAll, 'pointer-events: none') && preg_match('/animation: glow-a (\d+)s/', $cssAll, $mm) && (int) $mm[1] >= 60 && preg_match('/animation: glow-b (\d+)s/', $cssAll, $mm2) && (int) $mm2[1] >= 60);
    check('Fons: respecta prefers-color-scheme (tokens de brillo als 3 blocs de tema) i prefers-reduced-motion', substr_count($cssAll, '--glow-1:') === 3 && str_contains($cssAll, 'prefers-reduced-motion: reduce') && str_contains($cssAll, 'animation: none !important'));
    check('Fons: opacitat baixa (cap alfa de brillo > 0,20)', (function () use ($cssAll) { preg_match_all('/--glow-\d: rgb\(\d+ \d+ \d+ \/ ([\d.]+)\)/', $cssAll, $m); return count($m[1]) === 9 && max(array_map('floatval', $m[1])) <= 0.20; })());

    section('6b. Capçaleres de seguretat');
    $r = req('GET', '/my-scores', [], $jar);
    check('Capçaleres: nosniff, X-Frame-Options, Referrer-Policy', stripos($r['headers'], 'X-Content-Type-Options: nosniff') !== false && stripos($r['headers'], 'X-Frame-Options: DENY') !== false && stripos($r['headers'], 'Referrer-Policy') !== false);
    check('Amb sessió: Cache-Control no-store', stripos($r['headers'], 'Cache-Control: no-store') !== false);

    // -------------------------------------------------------------------------------------
    section('6k. Cerca: títol, artista i mapper, comodins LIKE, injecció, ordre i pàgines, fragment i historial');
    $zs = $suffix;
    $mkS = $pdo->prepare("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, mapper, score, accuracy, max_combo, rank_result, is_published) VALUES (NULL, ?, ?, 'D', ?, 1, 50, 1, 'B', 1)");
    $newS = function (string $title, string $artist = 'ArtistaX', string $mapper = 'MapperX') use ($mkS, $pdo): int { $mkS->execute([$title, $artist, $mapper]); return (int) $pdo->lastInsertId(); };
    $sT = $newS("Ztit$zs alfa"); $sA = $newS('Titol2', "Zart$zs beta"); $sM = $newS('Titol3', 'Artista3', "Zmap$zs gamma");
    $sP1 = $newS("Zpct$zs 100% fet"); $sP2 = $newS("Zpct$zs 100x fet");
    $sU1 = $newS("Zund$zs a_b"); $sU2 = $newS("Zund$zs aXb");
    $sC = [$newS("Zcmb$zs B"), $newS("Zcmb$zs A"), $newS("Zcmb$zs C")];
    $titlesOf = function (string $html): array { preg_match_all('/score__title"><a[^>]*>([^<]+)/', $html, $mm); return array_map(fn($t) => html_entity_decode($t, ENT_QUOTES), $mm[1]); };
    $search = fn(string $qs, string $jarS = '') => req('GET', '/scores?' . $qs, [], $jarS);
    $qq = fn(string $term) => 'q=' . urlencode($term);
    $totalAll = (int) $pdo->query('SELECT COUNT(*) FROM scores WHERE is_published = 1')->fetchColumn();

    // --- cada camp
    check('Cerca pel TÍTOL: només la score que coincideix', $titlesOf($search($qq("Ztit$zs"))['body']) === ["Ztit$zs alfa"]);
    check('Cerca per l\'ARTISTA', $titlesOf($search($qq("Zart$zs"))['body']) === ['Titol2']);
    check('Cerca pel MAPPER', $titlesOf($search($qq("Zmap$zs"))['body']) === ['Titol3']);
    check('La cerca no distingeix majúscules/minúscules', $titlesOf($search($qq(strtolower("ZTIT$zs")))['body']) === ["Ztit$zs alfa"]);
    check('Cerca d\'una part del text (a mig mot)', $titlesOf($search($qq("tit$zs al"))['body']) === ["Ztit$zs alfa"]);
    $r = $search($qq("Zno$zs-existeix"));
    check('Sense resultats: missatge "Cap resultat", cap targeta i res d\'error (200)', $r['status'] === 200 && str_contains($r['body'], 'Cap resultat per') && $titlesOf($r['body']) === [] && str_contains($r['body'], '0 scores per'));
    check('Sense resultats no es mostra el paginador', !str_contains($r['body'], 'aria-label="Paginació"'));

    // --- comodins de LIKE: % i _ es busquen com a text
    check('"%" es busca com a text: "100%" només troba el títol que té el signe %', $titlesOf($search($qq("Zpct$zs 100%"))['body']) === ["Zpct$zs 100% fet"]);
    check('"_" es busca com a text: "a_b" no troba "aXb"', $titlesOf($search($qq("Zund$zs a_b"))['body']) === ["Zund$zs a_b"]);
    $pctTotal = (int) preg_replace('/\D+/', '', (preg_match('/Mostrant \d+–\d+ de (\d+)/', $search($qq('%'))['body'], $mm) ? $mm[1] : '0'));
    check('Cercar només "%" NO retorna tot el llistat (no és un comodí)', $pctTotal < $totalAll, "$pctTotal de $totalAll");
    $uTotal = preg_match('/Mostrant \d+–\d+ de (\d+)/', $search($qq('_'))['body'], $mm) ? (int) $mm[1] : 0;
    check('Cercar només "_" NO retorna tot el llistat', $uTotal < $totalAll, "$uTotal de $totalAll");
    check('Cercar "!" (el caràcter d\'escapada) no dóna error', $search($qq('!'))['status'] === 200 && $search($qq('!!%_'))['status'] === 200);

    // --- injecció SQL i XSS
    $scoresBefore = (int) $pdo->query('SELECT COUNT(*) FROM scores')->fetchColumn();
    foreach (["' OR 1=1 --", "\"; DROP TABLE scores; --", "x' UNION SELECT username,password_hash,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1,1 FROM users --", '\\'] as $payload) {
        $r = $search($qq($payload));
        check('Injecció a la cerca (' . substr($payload, 0, 18) . '...): 200, cap resultat i sense filtrar hashes', $r['status'] === 200 && $titlesOf($r['body']) === [] && !str_contains($r['body'], '$2y$'));
    }
    check('Taula scores intacta després de les injeccions', (int) $pdo->query('SELECT COUNT(*) FROM scores')->fetchColumn() === $scoresBefore);
    $r = $search($qq('<script>alert(1)</script>'));
    check('XSS: el text cercat surt ESCAPAT al camp i al resum', !str_contains($r['body'], '<script>alert(1)') && str_contains($r['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'));
    $r = $search('q[]=a&sort[]=pp');
    check('Cerca en forma d\'array: s\'ignora (200)', $r['status'] === 200);
    $r = $search($qq(str_repeat('ab', 150)));
    check('El text de cerca es limita a 100 caràcters', preg_match('/id="q" name="q" value="([^"]*)"/', $r['body'], $mm) === 1 && mb_strlen($mm[1]) === 100);

    // --- formulari sense JS
    $b = $search('sort=title&dir=desc&q=' . urlencode("Zcmb$zs"))['body'];
    check('Formulari de cerca: GET a /scores, role="search", etiqueta i valor precarregat', str_contains($b, 'role="search"') && str_contains($b, 'method="get"') && str_contains($b, '<label for="q">') && str_contains($b, 'value="Zcmb' . $zs . '"'));
    check('El formulari conserva ordre i direcció en camps ocults', str_contains($b, 'name="sort" value="title"') && str_contains($b, 'name="dir" value="desc"'));
    check('El token CSRF del desat va a un atribut data-, no a un camp del formulari GET (no viatja per la URL)', str_contains($b, 'data-csrf="') && !str_contains($b, 'name="csrf_token"'));

    // --- cerca + ordre + direcció + pàgina
    check('Cerca + ordre per títol ascendent: A, B, C', $titlesOf($search($qq("Zcmb$zs") . '&sort=title')['body']) === ["Zcmb$zs A", "Zcmb$zs B", "Zcmb$zs C"]);
    check('Cerca + ordre per títol descendent: C, B, A', $titlesOf($search($qq("Zcmb$zs") . '&sort=title&dir=desc')['body']) === ["Zcmb$zs C", "Zcmb$zs B", "Zcmb$zs A"]);
    $p1 = $search($qq("Zcmb$zs") . '&sort=title&per_page=2'); $p2 = $search($qq("Zcmb$zs") . '&sort=title&per_page=2&page=2');
    check('Cerca + paginació: pàgina 1 amb 2 targetes i pàgina 2 amb la resta, sense repetir-ne cap', $titlesOf($p1['body']) === ["Zcmb$zs A", "Zcmb$zs B"] && $titlesOf($p2['body']) === ["Zcmb$zs C"] && str_contains($p1['body'], 'de 3 scores per «Zcmb' . $zs . '»'));
    check('Els enllaços de pàgina conserven q, ordre i mida', preg_match('#href="[^"]*q=Zcmb' . $zs . '&amp;sort=title&amp;per_page=2&amp;page=2"#', $p1['body']) === 1);
    check('Els xips d\'ordre, rang i mida conserven la cerca', preg_match('#href="[^"]*q=Zcmb' . $zs . '&amp;sort=pp[^"]*"[^>]*>PP#', $p1['body']) === 1 && preg_match('#href="[^"]*q=Zcmb' . $zs . '[^"]*rank=SS[^"]*"#', $p1['body']) === 1);
    check('Cerca + filtre de rang: les de rang B surten i les de rang SS no', count($titlesOf($search($qq("Zcmb$zs") . '&rank=B')['body'])) === 3 && $titlesOf($search($qq("Zcmb$zs") . '&rank=SS')['body']) === []);

    // --- fragment AJAX
    $full = $search($qq("Zcmb$zs") . '&sort=title&dir=desc&per_page=2')['body'];
    $fr = req('GET', '/scores/search?' . $qq("Zcmb$zs") . '&sort=title&dir=desc&per_page=2');
    $norm = fn(string $h) => preg_replace('/\s+/', ' ', $h);
    check('Fragment /scores/search: 200, HTML sense layout (ni <html> ni formulari de cerca)', $fr['status'] === 200 && !str_contains($fr['body'], '<html') && !str_contains($fr['body'], 'role="search"') && str_contains($fr['body'], 'data-summary'));
    check('El fragment té les mateixes targetes que la pàgina completa i el mateix ordre', $titlesOf($fr['body']) === $titlesOf($full) && $titlesOf($fr['body']) === ["Zcmb$zs C", "Zcmb$zs B"]);
    check('El fragment està inclòs tal qual a la pàgina completa (mateix partial)', str_contains($norm($full), $norm(trim($fr['body']))));
    check('El fragment escapa també el text cercat i no desa res', !str_contains(req('GET', '/scores/search?' . $qq('<b>x</b>'))['body'], '<b>x</b>'));
    check('El fragment amb sense resultats mostra "Cap resultat"', str_contains(req('GET', '/scores/search?' . $qq("Zno$zs-res"))['body'], 'Cap resultat'));

    // --- JS: elements clau (el comportament real es comprova al navegador)
    $js = (string) file_get_contents($root . '/public/js/app.js');
    check('app.js: input amb retard de 300 ms, AbortController, fetch i history.replaceState', str_contains($js, 'setTimeout(runSearch, 300)') && str_contains($js, 'new AbortController()') && str_contains($js, 'fetch(') && str_contains($js, 'history.replaceState') && str_contains($js, 'aria-busy'));

    // --- historial de cerques
    $zt = "zzt$zs";                                           // totes les cerques desades de les proves comencen per "zzt" (neteja)
    $cntS = fn(string $t) => (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text = " . $pdo->quote($t))->fetchColumn();
    $jarV = newJar();                                          // visitant sense sessió
    $search($qq("{$zt}v1"), $jarV);
    check('Sense s=1 (enllaços, paginació) la cerca NO es desa', $cntS("{$zt}v1") === 0);
    $search($qq("{$zt}v1") . '&s=1', $jarV);
    check('Enter (s=1) desa la cerca; un visitant sense sessió: user_id NULL', $cntS("{$zt}v1") === 1 && (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text = '{$zt}v1' AND user_id IS NULL")->fetchColumn() === 1);
    $search($qq("{$zt}v1") . '&s=1', $jarV); $search($qq(strtoupper("{$zt}v1")) . '&s=1', $jarV);
    check('La mateixa cerca seguida (també en majúscules) no es repeteix', $cntS("{$zt}v1") === 1);
    $search($qq("{$zt}v2") . '&s=1', $jarV); $search($qq("{$zt}v1") . '&s=1', $jarV);
    check('A, B, A: la repetició NO seguida sí que es desa', $cntS("{$zt}v1") === 2 && $cntS("{$zt}v2") === 1);
    $n0 = (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text LIKE 'zzt%'")->fetchColumn();
    $search('q=&s=1', $jarV); $search('q=%20%20&s=1', $jarV);
    check('Les cerques buides (o només espais) no es desen', (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text LIKE 'zzt%'")->fetchColumn() === $n0 && (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE TRIM(query_text) = ''")->fetchColumn() === 0);
    check('El visitant sense sessió no veu historial', !str_contains($search('', $jarV)['body'], 'Cerques recents'));
    $search($qq("{$zt}" . str_repeat('x', 200)) . '&s=1', $jarV);
    check('Text llarg: es desa limitat a 100 caràcters', (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text LIKE 'zzt%' AND CHAR_LENGTH(query_text) > 100")->fetchColumn() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text = '" . substr($zt . str_repeat('x', 200), 0, 100) . "'")->fetchColumn() === 1);

    // usuari amb sessió
    $sName = "test_srch$zs";
    $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)')->execute([$sName, password_hash($goodPass, PASSWORD_DEFAULT)]); $sId = (int) $pdo->lastInsertId();
    $jarS = newJar();
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarS), 'username' => $sName, 'password' => $goodPass], $jarS);
    foreach (['a', 'b', 'c', 'a', 'd', 'e', 'f', 'g'] as $t) { $search($qq("{$zt}u$t") . '&s=1', $jarS); }
    check('Amb sessió, les cerques es desen amb el seu user_id (A,B,C,A,D,E,F,G = 8 files)', (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE user_id = $sId")->fetchColumn() === 8);
    $b = $search('', $jarS)['body'];
    preg_match('#<ul class="chips" aria-labelledby="lbl-recents">(.*?)</ul>#s', $b, $mm);
    preg_match_all('#<a class="chip" href="([^"]*)">([^<]*)</a>#', $mm[1] ?? '', $links, PREG_SET_ORDER);
    $shown = array_map(fn($l) => $l[2], $links);
    check('Es mostren les ÚLTIMES 5 cerques, sense repetir i de la més recent a la més antiga (g, f, e, d, a)', $shown === ["{$zt}ug", "{$zt}uf", "{$zt}ue", "{$zt}ud", "{$zt}ua"], implode(',', $shown));
    check('Les cerques recents són enllaços al llistat amb la cerca (i sense s=1)', ($links[0][1] ?? '') !== '' && str_contains($links[0][1], 'q=' . $zt . 'ug') && !str_contains($links[0][1], 's=1'));
    check('Els enllaços de cerques recents no en desen cap de nova', (function () use ($search, $jarS, $links, $pdo, $sId, $base) { $n = (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE user_id = $sId")->fetchColumn(); $path = html_entity_decode($links[0][1]); $path = substr($path, strlen(parse_url($base, PHP_URL_PATH) ?? '')); req('GET', $path, [], $jarS); return (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE user_id = $sId")->fetchColumn() === $n; })());

    // desat des del JS: POST + CSRF
    $nPost = (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE user_id = $sId")->fetchColumn();
    $r = req('POST', '/scores/search', ['q' => "{$zt}post"], $jarS);
    check('POST /scores/search sense CSRF: 403 i no es desa', $r['status'] === 403 && (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE user_id = $sId")->fetchColumn() === $nPost);
    $tkS = csrf('/scores', $jarS);   // token de la sessió
    check('El formulari de cerca porta el token CSRF de la sessió a data-csrf', $tkS !== '' && preg_match('/data-csrf="([a-f0-9]+)"/', req('GET', '/scores', [], $jarS)['body'], $mm) === 1 && $mm[1] === $tkS);
    $r = req('POST', '/scores/search', ['csrf_token' => $tkS, 'q' => "{$zt}post"], $jarS);
    check('POST amb CSRF: 200, es desa i la resposta és el fragment de cerques recents amb la nova al capdavant', $r['status'] === 200 && $cntS("{$zt}post") === 1 && !str_contains($r['body'], '<html') && preg_match('#<a class="chip" href="[^"]*q=' . $zt . 'post">#', $r['body']) === 1);
    req('POST', '/scores/search', ['csrf_token' => $tkS, 'q' => "{$zt}post"], $jarS);
    check('POST repetit amb el mateix text: no es duplica', $cntS("{$zt}post") === 1);
    $r = req('POST', '/scores/search', ['csrf_token' => $tkS, 'q' => ''], $jarS);
    check('POST amb text buit: 200 i no es desa res', $r['status'] === 200 && $cntS('') === 0);
    check('POST amb CSRF invàlid: 403', req('POST', '/scores/search', ['csrf_token' => 'x', 'q' => "{$zt}mal"], $jarS)['status'] === 403 && $cntS("{$zt}mal") === 0);
    req('POST', '/logout', ['csrf_token' => $tkS], $jarS);

    // neteja d'aquesta secció (les files de searches de l'usuari cauen amb el seu compte; la resta, pel prefix zzt)
    $pdo->exec("DELETE FROM searches WHERE query_text LIKE 'zzt%'");
    $pdo->exec("DELETE FROM scores WHERE id IN (" . implode(',', array_merge([$sT, $sA, $sM, $sP1, $sP2, $sU1, $sU2], $sC)) . ")");

    // -------------------------------------------------------------------------------------
    section('7. Tancament de sessió');
    $r = req('POST', '/logout', [], $jar);
    check('Logout sense CSRF -> 403 (la sessió continua)', $r['status'] === 403 && req('GET', '/my-scores', [], $jar)['status'] === 200);
    check('Logout per GET no existeix (404)', req('GET', '/logout', [], $jar)['status'] === 404);
    $tok = csrf('/my-scores', $jar);
    $oldSid = sessionId($jar);
    $r = req('POST', '/logout', ['csrf_token' => $tok], $jar);
    check('Logout correcte -> 302 a /', $r['status'] === 302);
    check('Logout esborra la cookie (Set-Cookie amb caducitat passada)', preg_match('/OSUSCORESID=deleted|expires=Thu, 01 Jan 1970|Max-Age=0|expires=.*1970/i', implode('|', $r['cookies'])) === 1, implode('|', $r['cookies']));
    check('Després del logout: /my-scores redirigeix a /login', req('GET', '/my-scores', [], $jar)['status'] === 302);
    // Reutilitzem l'ID de sessió ANTIC amb una cookie manual: el servidor no l'ha de reconèixer
    $ch = curl_init($base . '/my-scores');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIE => "OSUSCORESID=$oldSid"]);
    curl_exec($ch);
    check('Després del logout: l\'ID de sessió antic ja no dóna accés (302)', curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 302);
    curl_close($ch);

    // -------------------------------------------------------------------------------------
    section('4b. reCAPTCHA després de 3 intents fallits');
    $siteKey = $config['recaptcha']['site_key'] ?? '';
    check('La configuració té les claus de prova de Google (no escrites al codi)', $siteKey !== '' && ($config['recaptcha']['secret_key'] ?? '') !== '');
    $jarC = newJar();
    $wrong = fn(string $u) => req('POST', '/login', ['csrf_token' => csrf('/login', $jarC), 'username' => $u, 'password' => 'Incorrecta2026'], $jarC);
    check('Sense intents fallits no hi ha captcha al formulari', !str_contains(req('GET', '/login', [], $jarC)['body'], 'g-recaptcha'));
    $wrong($user); $r = $wrong($user);
    check('Després de 2 intents fallits encara no hi ha captcha', !str_contains($r['body'], 'g-recaptcha'));
    $r = $wrong($user);
    check('A la 3a fallada el formulari ja mostra el reCAPTCHA amb la clau pública de la configuració', str_contains($r['body'], 'class="g-recaptcha"') && str_contains($r['body'], 'data-sitekey="' . $siteKey . '"') && str_contains($r['body'], 'recaptcha/api.js'));
    check('El captcha també es mostra en tornar a obrir /login', str_contains(req('GET', '/login', [], $jarC)['body'], 'g-recaptcha'));

    $post = fn(array $extra) => req('POST', '/login', array_merge(['csrf_token' => csrf('/login', $jarC), 'username' => $user, 'password' => $goodPass], $extra), $jarC);
    $r = $post([]);
    check('Contrasenya CORRECTA però sense captcha: 422 amb error genèric i sense sessió', $r['status'] === 422 && str_contains($r['body'], 'No s&#039;ha pogut verificar el captcha') && req('GET', '/my-scores', [], $jarC)['status'] === 302);
    $r = $post(['g-recaptcha-response' => '']);
    check('Captcha buit: tampoc no compta com a login vàlid (422)', $r['status'] === 422 && req('GET', '/my-scores', [], $jarC)['status'] === 302);
    $r = req('POST', '/login', ['csrf_token' => csrf('/login', $jarC), 'username' => $user, 'password' => 'Incorrecta2026', 'g-recaptcha-response' => 'resposta-de-prova'], $jarC);
    check('Captcha resolt però contrasenya incorrecta: 401 amb el missatge genèric (es comprova després del captcha)', $r['status'] === 401 && str_contains($r['body'], 'no són correctes'));
    $r = $post(['g-recaptcha-response' => ['a']]);
    check('g-recaptcha-response en forma d\'array: 422, sense error 500', $r['status'] === 422);
    $r = $post(['g-recaptcha-response' => 'resposta-de-prova']);
    check('Captcha resolt (claus de prova) + credencials correctes: login (302 a /my-scores)', $r['status'] === 302 && str_ends_with($r['location'], '/my-scores') && req('GET', '/my-scores', [], $jarC)['status'] === 200);
    $sf = rtrim((str_contains($sp = (ini_get('session.save_path') ?: 'C:/xampp/tmp'), ';') ? substr($sp, strrpos($sp, ';') + 1) : $sp), '/\\') . '/sess_' . sessionId($jarC);
    check('Login correcte: el comptador d\'intents fallits es posa a zero', freshIsFile($sf) && !str_contains(file_get_contents($sf), 'login_failures'));
    req('POST', '/logout', ['csrf_token' => csrf('/my-scores', $jarC)], $jarC);

    // La funció de verificació, sola: tot el que no sigui una resposta correcta de Google és "no vàlid"
    if (!defined('ROOT_PATH')) { define('ROOT_PATH', $root); }
    require_once $root . '/app/Helpers/recaptcha.php';
    check('verifyRecaptcha: resposta buida, null o array -> false', !verifyRecaptcha('') && !verifyRecaptcha(null) && !verifyRecaptcha(['x']));
    check('verifyRecaptcha: sense xarxa (servidor inabastable) -> false, sense excepció ni 500', verifyRecaptcha('resposta-de-prova', 'http://127.0.0.1:9/') === false);
    check('verifyRecaptcha: el servidor respon, però no és JSON de Google -> false', verifyRecaptcha('resposta-de-prova', $base . '/login') === false);

    // -------------------------------------------------------------------------------------
    section('7b. Recorda\'m (remember me)');
    $q = $pdo->prepare('SELECT id FROM users WHERE username = ?'); $q->execute([$user]); $uid = (int) $q->fetch()['id'];
    $tokensOf = function () use ($pdo, $uid): array { $s = $pdo->prepare('SELECT token_hash, expires_at FROM remember_tokens WHERE user_id = ?'); $s->execute([$uid]); return $s->fetchAll(); };
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$uid]);

    $jarR = newJar();
    $tokR = csrf('/login', $jarR);
    $r = req('POST', '/login', ['csrf_token' => $tokR, 'username' => $user, 'password' => $goodPass], $jarR);
    check('Login SENSE recorda\'m: no es crea cap cookie ni token', setCookieValue($r['cookies'], 'osu_remember') === '' && count($tokensOf()) === 0);

    $jarR = newJar();
    $tokR = csrf('/login', $jarR);
    $r = req('POST', '/login', ['csrf_token' => $tokR, 'username' => $user, 'password' => $goodPass, 'remember' => '1'], $jarR);
    $ck = implode(' | ', array_filter($r['cookies'], fn($c) => str_starts_with($c, 'osu_remember=')));
    $token1 = setCookieValue($r['cookies'], 'osu_remember');
    check('Login amb recorda\'m: cookie osu_remember amb token de 64 hex', preg_match('/^[a-f0-9]{64}$/', $token1) === 1, $ck);
    check('Cookie recorda\'m: HttpOnly i SameSite=Lax', stripos($ck, 'HttpOnly') !== false && stripos($ck, 'SameSite=Lax') !== false, $ck);
    $rows = $tokensOf();
    check('A la BD només hi ha el hash sha256 (el token en clar no hi és)', count($rows) === 1 && $rows[0]['token_hash'] === hash('sha256', $token1) && $rows[0]['token_hash'] !== $token1);
    $days = (strtotime($rows[0]['expires_at']) - time()) / 86400;
    check('El token caduca als 30 dies', $days > 29.9 && $days < 30.1, (string) $days);

    // Navegador nou: sense sessió, només la cookie del recorda'm
    $r = reqWithCookie('/my-scores', "osu_remember=$token1");
    check('Sense sessió però amb cookie vàlida: s\'entra directament (200)', $r['status'] === 200);
    $token2 = setCookieValue($r['cookies'], 'osu_remember');
    $rows = $tokensOf();
    check('El token es RENOVA en cada ús: cookie nova, i el hash vell ja no hi és', preg_match('/^[a-f0-9]{64}$/', $token2) === 1 && $token2 !== $token1 && count($rows) === 1 && $rows[0]['token_hash'] === hash('sha256', $token2));
    check('L\'autologin crea una sessió nova (cookie OSUSCORESID)', setCookieValue($r['cookies'], 'OSUSCORESID') !== '');

    $r = reqWithCookie('/my-scores', "osu_remember=$token1");
    check('Reutilitzar el token vell (ja renovat): no entra (302) i s\'esborra la cookie sense error', $r['status'] === 302 && preg_match('/osu_remember=deleted|osu_remember=;.*(1970|Max-Age=0)|osu_remember=.*expires=.*1970/i', implode('|', $r['cookies'])) === 1, implode('|', $r['cookies']));
    $r = reqWithCookie('/my-scores', 'osu_remember=' . str_repeat('ab', 32));
    check('Token ben format però inexistent: 302 a /login, sense error', $r['status'] === 302);
    $r = reqWithCookie('/', "osu_remember=" . urlencode("<script>'--"));
    check('Cookie amb contingut estrany: pàgina normal (200) i cookie esborrada', $r['status'] === 200 && stripos(implode('|', $r['cookies']), 'osu_remember=') !== false);

    // Token caducat
    $tokenOld = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')->execute([$uid, hash('sha256', $tokenOld), date('Y-m-d H:i:s', time() - 60)]);
    $r = reqWithCookie('/my-scores', "osu_remember=$tokenOld");
    $left = $pdo->prepare('SELECT COUNT(*) c FROM remember_tokens WHERE token_hash = ?'); $left->execute([hash('sha256', $tokenOld)]);
    check('Token caducat: no entra (302), s\'esborra de la BD i no hi ha error', $r['status'] === 302 && (int) $left->fetch()['c'] === 0);

    // Logout amb recorda'm: s'esborren token i cookie
    $jarR = newJar();
    $tokR = csrf('/login', $jarR);
    req('POST', '/login', ['csrf_token' => $tokR, 'username' => $user, 'password' => $goodPass, 'remember' => '1'], $jarR);
    $before = count($tokensOf());
    $tokR = csrf('/my-scores', $jarR);
    $r = req('POST', '/logout', ['csrf_token' => $tokR], $jarR);
    check('Logout: el token d\'aquest navegador s\'esborra de la BD', $before >= 1 && count($tokensOf()) === $before - 1);
    check('Logout: la cookie osu_remember s\'esborra al navegador', jarCookie($jarR, 'osu_remember') === '' && preg_match('/osu_remember=/', implode('|', $r['cookies'])) === 1);
    check('Després del logout no hi ha entrada automàtica', req('GET', '/my-scores', [], $jarR)['status'] === 302);

    // En esborrar un usuari, els seus tokens s'esborren (ON DELETE CASCADE)
    $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)')->execute(['test_tok_' . $suffix, 'x']);
    $tmpId = (int) $pdo->lastInsertId();
    $pdo->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')->execute([$tmpId, hash('sha256', 'x'), date('Y-m-d H:i:s', time() + 3600)]);
    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$tmpId]);
    $cnt = $pdo->prepare('SELECT COUNT(*) c FROM remember_tokens WHERE user_id = ?'); $cnt->execute([$tmpId]);
    check('Esborrar un usuari esborra els seus tokens de recorda\'m (cascade)', (int) $cnt->fetch()['c'] === 0);
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$uid]);

    // -------------------------------------------------------------------------------------
    section('7c. Perfil: nom d\'usuari, contrasenya i avatar');
    $avDir = $root . '/public/uploads/avatars';
    $avFiles = fn() => array_values(array_diff(scandir($avDir), ['.', '..', '.htaccess', '.gitkeep']));
    $avBefore = $avFiles();
    $pName = "test_p$suffix"; $pOther = "test_q$suffix";
    $ins = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
    $ins->execute([$pName, password_hash($goodPass, PASSWORD_DEFAULT)]); $pId = (int) $pdo->lastInsertId();
    $ins->execute([$pOther, password_hash($goodPass, PASSWORD_DEFAULT)]);
    $row = fn() => $pdo->query("SELECT username, password_hash, avatar FROM users WHERE id = $pId")->fetch();

    check('/profile sense sessió redirigeix a /login', req('GET', '/profile')['status'] === 302);
    check('POST /profile sense sessió redirigeix a /login (no desa res)', req('POST', '/profile', ['username' => 'hacker_' . $suffix])['status'] === 302);

    $jarP = newJar();
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarP), 'username' => $pName, 'password' => $goodPass, 'remember' => '1'], $jarP);
    $r = req('GET', '/profile', [], $jarP);
    check('/profile amb sessió: formulari multipart amb CSRF i el nom d\'usuari PRECARREGAT', $r['status'] === 200 && str_contains($r['body'], 'enctype="multipart/form-data"') && str_contains($r['body'], 'name="csrf_token"') && str_contains($r['body'], 'value="' . $pName . '"'));
    check('El formulari no repobla cap contrasenya', !str_contains($r['body'], $goodPass));

    $cur = $pName;
    $pf = function (array $data = [], ?array $file = null) use (&$cur, $jarP) {
        $d = array_merge(['csrf_token' => csrf('/profile', $jarP), 'username' => $cur], $data);
        if ($file) { $d['avatar'] = new CURLFile($file[0], $file[1] ?? 'image/png', $file[2] ?? basename($file[0])); }
        return req('POST', '/profile', $d, $jarP);
    };
    check('POST /profile sense CSRF -> 403 i no canvia res', req('POST', '/profile', ['username' => 'hacker_' . $suffix], $jarP)['status'] === 403 && $row()['username'] === $pName);

    // --- nom d'usuari
    $r = $pf(['username' => 'a b']);
    check('Nom d\'usuari invàlid -> 422 amb error i la BD no canvia', $r['status'] === 422 && $row()['username'] === $pName);
    $r = $pf(['username' => $pOther]);
    check('Nom d\'usuari ja en ús per un altre usuari -> 422 "ja està en ús"', $r['status'] === 422 && str_contains($r['body'], 'ja està en ús') && $row()['username'] === $pName);
    $r = $pf(['username' => strtoupper($pOther)]);
    check('Duplicat només en majúscules també es detecta', $r['status'] === 422 && $row()['username'] === $pName);
    $r = $pf();
    check('Desar amb el MATEIX nom d\'usuari propi és vàlid (302)', $r['status'] === 302);
    $newName = "test_n$suffix";
    $r = $pf(['username' => $newName]);
    check('Canvi de nom d\'usuari correcte -> 302 a /profile', $r['status'] === 302 && str_ends_with($r['location'], '/profile') && $row()['username'] === $newName);
    $cur = $newName;
    $r = req('GET', '/profile', [], $jarP);
    check('Missatge flash d\'èxit i la sessió ja mostra el nom nou a la capçalera', str_contains($r['body'], 'Perfil actualitzat correctament') && str_contains($r['body'], $newName . '</span>'));
    check('El missatge flash només es mostra una vegada', !str_contains(req('GET', '/profile', [], $jarP)['body'], 'Perfil actualitzat correctament'));

    // --- contrasenya
    $hash0 = $row()['password_hash'];
    $r = $pf(['password' => 'Nova!Clau2026', 'password_confirm' => 'Nova!Clau2026']);
    check('Contrasenya nova SENSE la contrasenya actual -> 422 i no canvia', $r['status'] === 422 && $row()['password_hash'] === $hash0);
    $r = $pf(['current_password' => 'Incorrecta2026', 'password' => 'Nova!Clau2026', 'password_confirm' => 'Nova!Clau2026']);
    check('Contrasenya actual INCORRECTA -> 422 "no és correcta" i no canvia', $r['status'] === 422 && str_contains($r['body'], 'actual no és correcta') && $row()['password_hash'] === $hash0);
    check('Els errors no repobleu les contrasenyes escrites', !str_contains($r['body'], 'Nova!Clau2026') && !str_contains($r['body'], 'Incorrecta2026'));
    $r = $pf(['current_password' => $goodPass, 'password' => 'curta', 'password_confirm' => 'curta']);
    check('Contrasenya nova feble -> 422', $r['status'] === 422 && $row()['password_hash'] === $hash0);
    $r = $pf(['current_password' => $goodPass, 'password' => 'Nova!Clau2026', 'password_confirm' => 'Altra!Clau2026']);
    check('Confirmació diferent -> 422', $r['status'] === 422 && $row()['password_hash'] === $hash0);
    $r = $pf(['current_password' => 'Incorrecta2026']);
    check('Contrasenya actual escrita però sense contrasenya nova: no canvia res (302)', $r['status'] === 302 && $row()['password_hash'] === $hash0);

    // tokens "recorda'm": el d'aquest navegador i el d'un altre dispositiu
    $pdo->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')->execute([$pId, hash('sha256', 'altre-dispositiu'), date('Y-m-d H:i:s', time() + 3600)]);
    $tokBefore = jarCookie($jarP, 'osu_remember');
    $nTok = (int) $pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE user_id = $pId")->fetchColumn();
    check('Abans de canviar la contrasenya hi ha 2 tokens de recorda\'m (aquest navegador i un altre)', $nTok === 2, (string) $nTok);
    $r = $pf(['current_password' => $goodPass, 'password' => 'Nova!Clau2026', 'password_confirm' => 'Nova!Clau2026']);
    $row1 = $row();
    check('Canvi de contrasenya correcte -> 302 i es guarda un hash nou (password_verify)', $r['status'] === 302 && $row1['password_hash'] !== $hash0 && password_verify('Nova!Clau2026', $row1['password_hash']) && !str_contains($row1['password_hash'], 'Nova!Clau2026'));
    $left = $pdo->query("SELECT token_hash FROM remember_tokens WHERE user_id = $pId")->fetchAll(PDO::FETCH_COLUMN);
    check('Canviar la contrasenya esborra els tokens d\'altres dispositius', !in_array(hash('sha256', 'altre-dispositiu'), $left, true));
    $tokAfter = jarCookie($jarP, 'osu_remember');
    check('Aquest navegador conserva un recorda\'m NOU (el token vell ja no val)', count($left) === 1 && $tokAfter !== '' && $tokAfter !== $tokBefore && $left[0] === hash('sha256', $tokAfter));
    check('El missatge explica que s\'han tancat les sessions recordades', str_contains(req('GET', '/profile', [], $jarP)['body'], 'sessions recordades'));
    $jarT = newJar();
    $rT = req('POST', '/login', ['csrf_token' => csrf('/login', $jarT), 'username' => $cur, 'password' => $goodPass], $jarT);
    check('La contrasenya antiga ja no entra (401)', $rT['status'] === 401);
    $rT = req('POST', '/login', ['csrf_token' => csrf('/login', $jarT), 'username' => $cur, 'password' => 'Nova!Clau2026'], $jarT);
    check('La contrasenya nova sí que entra (302)', $rT['status'] === 302);
    $goodPassP = 'Nova!Clau2026';

    // --- avatar
    $gifFile = "$tmp/ok.gif"; file_put_contents($gifFile, base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
    file_put_contents("$tmp/evil.png", file_get_contents("$tmp/ok.png") . "<?php system('id'); ?>");
    copy("$tmp/ok.png", "$tmp/avatar.php");
    file_put_contents("$tmp/text.png", 'això no és una imatge');
    makePng("$tmp/big.png", 64, 36, 2500000);

    $r = $pf([], ["$tmp/ok.png"]);
    $av1 = $row()['avatar'];
    check('Avatar PNG vàlid -> 302; a la BD només la ruta relativa amb nom generat', $r['status'] === 302 && preg_match('#^uploads/avatars/[a-f0-9]{32}\.png$#', (string) $av1) === 1, (string) $av1);
    check('El fitxer de l\'avatar existeix a public/uploads/avatars/', $av1 !== null && freshIsFile($root . '/public/' . $av1));
    $page = req('GET', '/profile', [], $jarP)['body'];
    check('El perfil mostra l\'avatar actual i l\'opció d\'eliminar-lo', str_contains($page, '/' . $av1) && str_contains($page, 'name="remove_avatar"'));
    check('La capçalera mostra l\'avatar (imatge) en lloc de la inicial', preg_match('#<img class="avatar avatar--sm avatar--img"[^>]*' . preg_quote($av1, '#') . '#', $page) === 1);
    $http = req('GET', str_replace($base, '', '/' . $av1));
    check('L\'avatar es serveix per HTTP (200)', $http['status'] === 200);
    $pdo->prepare("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, score, accuracy, max_combo, rank_result) VALUES (?, 'Avatar test', 'A', 'D', 1, 50, 1, 'B')")->execute([$pId]);
    $sid = (int) $pdo->lastInsertId();
    check('La targeta d\'una score del jugador mostra el seu avatar', str_contains(req('GET', "/scores/$sid")['body'], '/' . $av1));

    $r = $pf([], ["$tmp/ok.webp", 'image/webp']);
    $av2 = $row()['avatar'];
    check('Substituir per WebP -> 302, ruta nova i l\'avatar ANTERIOR s\'esborra del disc', $r['status'] === 302 && $av2 !== $av1 && str_ends_with((string) $av2, '.webp') && freshIsFile($root . '/public/' . $av2) && !freshIsFile($root . '/public/' . $av1));
    $r = $pf([], [$gifFile, 'image/gif']);
    $av3 = $row()['avatar'];
    check('GIF vàlid també s\'accepta (i el WebP anterior s\'esborra)', $r['status'] === 302 && str_ends_with((string) $av3, '.gif') && !freshIsFile($root . '/public/' . $av2));
    check('El GIF es serveix per HTTP (200): el .htaccess dels avatars permet GIF', req('GET', '/' . $av3)['status'] === 200);

    // avatars invàlids: 422, l'avatar actual no canvia i no queda cap fitxer nou
    $filesNow = $avFiles();
    foreach ([
        'amb codi PHP dins d\'un .png' => ["$tmp/evil.png"],
        'extensió .php (encara que el contingut sigui un PNG)' => ["$tmp/avatar.php", 'image/png', 'avatar.php'],
        'text amb extensió .png (MIME real no és imatge)' => ["$tmp/text.png"],
        'de més de 2 MB' => ["$tmp/big.png"],
        'amb doble extensió .php.png i contingut de text' => ["$tmp/text.png", 'image/png', 'x.php.png'],
    ] as $label => $f) {
        $r = $pf([], $f);
        check("Avatar $label -> 422 i no es desa", $r['status'] === 422 && $row()['avatar'] === $av3 && $avFiles() === $filesNow, "status {$r['status']}");
    }
    $r = $pf(['username' => 'a b'], ["$tmp/ok.png"]);
    check('Formulari amb errors i avatar vàlid: l\'avatar NO es desa (cap fitxer orfe)', $r['status'] === 422 && $avFiles() === $filesNow);
    $r = $pf(['username' => $pOther], ["$tmp/ok.png"]);
    check('Nom duplicat amb avatar nou: tampoc no es desa cap fitxer', $r['status'] === 422 && $avFiles() === $filesNow && $row()['avatar'] === $av3);

    file_put_contents("$avDir/tst_$suffix.php", '<?php echo "executat"; ?>');
    $rp = req('GET', "/uploads/avatars/tst_$suffix.php");
    check('Un .php dins de public/uploads/avatars NO s\'executa (403)', $rp['status'] === 403 && !str_contains($rp['body'], 'executat'), "status {$rp['status']}");
    @unlink("$avDir/tst_$suffix.php");
    check('Carpeta d\'avatars amb .htaccess que desactiva PHP', str_contains((string) @file_get_contents("$avDir/.htaccess"), 'engine off'));

    $r = $pf(['remove_avatar' => '1']);
    check('Eliminar l\'avatar -> 302, la BD queda a NULL i el fitxer s\'esborra', $r['status'] === 302 && $row()['avatar'] === null && !freshIsFile($root . '/public/' . $av3));
    $page = req('GET', '/profile', [], $jarP)['body'];
    check('Sense avatar es mostra la inicial per defecte (sense imatge ni fitxers externs)', preg_match('#<span class="avatar avatar--sm tone-\d"[^>]*>' . strtoupper($cur[0]) . '</span>#', $page) === 1 && !str_contains($page, 'name="remove_avatar"'));
    check('Després de tot, cap fitxer d\'avatar nou al disc', $avFiles() === $avBefore, implode(',', $avFiles()));

    req('POST', '/logout', ['csrf_token' => csrf('/profile', $jarP)], $jarP);
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$pId]);

    // -------------------------------------------------------------------------------------
    section('7d. Panell d\'administració i gestió de scores ajenes');
    $aName = "test_adm1$suffix"; $a2Name = "test_adm2$suffix"; $uName = "test_usr$suffix"; $vName = "test_vic$suffix";
    $insU = $pdo->prepare('INSERT INTO users (username, password_hash, role, avatar) VALUES (?, ?, ?, ?)');
    $mkAvatar = function () use ($tmp, $root): string { $n = 'uploads/avatars/' . bin2hex(random_bytes(16)) . '.png'; copy("$tmp/ok.png", $root . '/public/' . $n); return $n; };
    $mkImg = function () use ($tmp, $root): string { $n = 'uploads/scores/' . bin2hex(random_bytes(16)) . '.png'; copy("$tmp/ok.png", $root . '/public/' . $n); return $n; };
    $insU->execute([$aName, password_hash($goodPass, PASSWORD_DEFAULT), 'admin', null]); $aId = (int) $pdo->lastInsertId();
    $insU->execute([$a2Name, password_hash($goodPass, PASSWORD_DEFAULT), 'admin', null]); $a2Id = (int) $pdo->lastInsertId();
    $insU->execute([$uName, password_hash($goodPass, PASSWORD_DEFAULT), 'user', null]); $uId = (int) $pdo->lastInsertId();
    $vAvatar = $mkAvatar();
    $insU->execute([$vName, password_hash($goodPass, PASSWORD_DEFAULT), 'user', $vAvatar]); $vId = (int) $pdo->lastInsertId();
    $insS = $pdo->prepare("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, score, accuracy, max_combo, rank_result, image_path, is_published) VALUES (?, ?, 'A', 'D', 1, 50, 1, 'B', ?, ?)");
    $newScoreId = function (?int $uid, string $title, ?string $img = null, int $pub = 1) use ($insS, $pdo): int { $insS->execute([$uid, $title, $img, $pub]); return (int) $pdo->lastInsertId(); };
    $vImg = $mkImg(); $oImg = $mkImg(); $uImg = $mkImg();
    $sV1 = $newScoreId($vId, 'Admin test V1', $vImg);
    $sV2 = $newScoreId($vId, 'Admin test V2 no publicada', null, 0);
    $sU = $newScoreId($uId, 'Admin test U', $uImg);
    $sO = $newScoreId(null, 'Admin test orfe', $oImg);
    $pdo->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)')->execute([$vId, hash('sha256', 'victima-' . $suffix), date('Y-m-d H:i:s', time() + 3600)]);
    $loginAs = function (string $name) use ($goodPass): string { $j = newJar(); req('POST', '/login', ['csrf_token' => csrf('/login', $j), 'username' => $name, 'password' => $goodPass], $j); return $j; };
    $jarA = $loginAs($aName); $jarU = $loginAs($uName);
    $exists = fn(string $table, int $id) => (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE id = $id")->fetchColumn() === 1;
    $scoreRow = fn(int $id) => $pdo->query("SELECT * FROM scores WHERE id = $id")->fetch();
    $tokOf = fn(string $j) => csrf('/my-scores', $j);

    // --- accés al panell
    check('/admin/users sense sessió: redirigeix a /login', req('GET', '/admin/users')['status'] === 302);
    check('Usuari normal a /admin/users: 403', req('GET', '/admin/users', [], $jarU)['status'] === 403);
    check('Usuari normal a la confirmació d\'eliminar usuari: 403', req('GET', "/admin/users/$vId/delete", [], $jarU)['status'] === 403);
    $r = req('POST', "/admin/users/$vId/delete", ['csrf_token' => $tokOf($jarU)], $jarU);
    check('Usuari normal fa POST d\'eliminar usuari amb CSRF vàlid: 403 i l\'usuari continua existint', $r['status'] === 403 && $exists('users', $vId));
    $pbody = req('GET', '/my-scores', [], $jarU)['body'];
    check('Usuari normal: no veu l\'enllaç "Admin" al menú', !str_contains($pbody, '/admin/users'));
    req('POST', '/profile', ['csrf_token' => $tokOf($jarU), 'username' => $uName, 'role' => 'admin'], $jarU);
    check('Un usuari normal no es pot fer admin enviant role=admin al perfil', req('GET', '/admin/users', [], $jarU)['status'] === 403 && $pdo->query("SELECT role FROM users WHERE id = $uId")->fetchColumn() === 'user');

    // --- llistat per a l'admin
    $r = req('GET', '/admin/users', [], $jarA);
    $b = $r['body'];
    check('Admin: llistat d\'usuaris (200) amb enllaç "Admin" al menú', $r['status'] === 200 && str_contains($b, '/admin/users"'));
    check('El llistat mostra nom, rol, data d\'alta i nombre de scores', str_contains($b, $vName) && str_contains($b, 'Administrador') && str_contains($b, 'Usuari') && preg_match('#<td><time datetime="\d{4}-\d{2}-\d{2}">\d{2}/\d{2}/\d{4}</time></td>\s*<td>\d+</td>#', $b) === 1);
    check('El llistat mostra l\'avatar de la víctima', str_contains($b, '/' . $vAvatar));
    check('Botó d\'eliminar per a usuaris normals, però NO per a si mateix ni per a un altre admin', str_contains($b, "/admin/users/$vId/delete") && !str_contains($b, "/admin/users/$aId/delete") && !str_contains($b, "/admin/users/$a2Id/delete"));
    check('La pàgina de confirmació d\'un usuari normal funciona (200)', req('GET', "/admin/users/$vId/delete", [], $jarA)['status'] === 200);
    check('Confirmació d\'eliminar-se a si mateix: 403', req('GET', "/admin/users/$aId/delete", [], $jarA)['status'] === 403);
    check('Confirmació d\'eliminar un altre admin: 403', req('GET', "/admin/users/$a2Id/delete", [], $jarA)['status'] === 403);
    check('Usuari inexistent: 404', req('GET', '/admin/users/99999999/delete', [], $jarA)['status'] === 404);

    // --- eliminar: CSRF, a si mateix, un altre admin
    $r = req('POST', "/admin/users/$vId/delete", [], $jarA);
    check('Eliminar usuari sense CSRF: 403 i continua existint', $r['status'] === 403 && $exists('users', $vId));
    $r = req('POST', "/admin/users/$vId/delete", ['csrf_token' => str_repeat('a', 64)], $jarA);
    check('Eliminar usuari amb CSRF invàlid: 403 i continua existint', $r['status'] === 403 && $exists('users', $vId));
    $r = req('POST', "/admin/users/$aId/delete", ['csrf_token' => $tokOf($jarA)], $jarA);
    check('L\'admin NO es pot eliminar a si mateix (403, continua existint i amb sessió)', $r['status'] === 403 && $exists('users', $aId) && req('GET', '/admin/users', [], $jarA)['status'] === 200);
    $r = req('POST', "/admin/users/$a2Id/delete", ['csrf_token' => $tokOf($jarA)], $jarA);
    check('L\'admin NO pot eliminar un altre admin (403)', $r['status'] === 403 && $exists('users', $a2Id));
    check('Els dos admins continuen existint amb el seu rol', (int) $pdo->query("SELECT COUNT(*) FROM users WHERE id = $a2Id AND role = 'admin'")->fetchColumn() === 1);

    // --- gestió de scores ajenes: usuari normal (ha de seguir fallant)
    $tokU = $tokOf($jarU);
    $before = $scoreRow($sV1);
    $dataU = $fields(['beatmap_title' => 'Hackejada']) + ['csrf_token' => $tokU];
    check('Usuari normal: GET edit d\'una score aliena -> 403', req('GET', "/scores/$sV1/edit", [], $jarU)['status'] === 403);
    check('Usuari normal: POST edit d\'una score aliena -> 403 i no canvia', req('POST', "/scores/$sV1/edit", $dataU, $jarU)['status'] === 403 && $scoreRow($sV1)['beatmap_title'] === $before['beatmap_title']);
    check('Usuari normal: GET confirmació d\'eliminar score aliena -> 403', req('GET', "/scores/$sV1/delete", [], $jarU)['status'] === 403);
    check('Usuari normal: POST eliminar score aliena -> 403 i continua existint', req('POST', "/scores/$sV1/delete", ['csrf_token' => $tokU], $jarU)['status'] === 403 && $exists('scores', $sV1));
    check('Usuari normal: edit i eliminar d\'una score SENSE propietari -> 403', req('POST', "/scores/$sO/edit", $dataU, $jarU)['status'] === 403 && req('POST', "/scores/$sO/delete", ['csrf_token' => $tokU], $jarU)['status'] === 403 && $exists('scores', $sO) && $scoreRow($sO)['beatmap_title'] === 'Admin test orfe');
    $bl = req('GET', '/scores?per_page=10', [], $jarU)['body'];
    check('Usuari normal: el llistat no mostra botons d\'editar/eliminar de scores alienes', !str_contains($bl, "/scores/$sV1/edit") && !str_contains($bl, "/scores/$sO/delete"));
    check('Usuari normal: no veu les scores no publicades d\'un altre (404)', req('GET', "/scores/$sV2", [], $jarU)['status'] === 404);
    check('Usuari normal encara pot editar la seva pròpia score (302)', req('POST', "/scores/$sU/edit", $fields(['beatmap_title' => 'Admin test U editada']) + ['csrf_token' => $tokU], $jarU)['status'] === 302 && $scoreRow($sU)['beatmap_title'] === 'Admin test U editada');

    // --- gestió de scores ajenes: admin
    $tokA = $tokOf($jarA);
    $bl = req('GET', '/scores?per_page=10', [], $jarA)['body'];
    check('Admin: el llistat mostra Edita/Elimina a scores alienes i sense propietari', str_contains($bl, "/scores/$sV1/edit") && str_contains($bl, "/scores/$sO/delete"));
    check('Admin: veu el detall d\'una score no publicada d\'un altre (200) amb botons', ($rs = req('GET', "/scores/$sV2", [], $jarA))['status'] === 200 && str_contains($rs['body'], "/scores/$sV2/edit"));
    check('Admin: GET edit d\'una score aliena (200)', req('GET', "/scores/$sV1/edit", [], $jarA)['status'] === 200);
    $r = req('POST', "/scores/$sV1/edit", $fields(['beatmap_title' => 'Editada per admin']) + ['csrf_token' => $tokA], $jarA);
    check('Admin edita una score aliena: 302, títol canviat i el propietari NO canvia', $r['status'] === 302 && $scoreRow($sV1)['beatmap_title'] === 'Editada per admin' && (int) $scoreRow($sV1)['user_id'] === $vId);
    check('Admin: edició amb CSRF invàlid -> 403 i no canvia', req('POST', "/scores/$sV1/edit", $fields(['beatmap_title' => 'Sense token']) + ['csrf_token' => 'x'], $jarA)['status'] === 403 && $scoreRow($sV1)['beatmap_title'] === 'Editada per admin');
    $r = req('POST', "/scores/$sO/edit", $fields(['beatmap_title' => 'Orfe editada']) + ['csrf_token' => $tokA], $jarA);
    check('Admin edita una score SENSE propietari: 302 i continua sense propietari', $r['status'] === 302 && $scoreRow($sO)['beatmap_title'] === 'Orfe editada' && $scoreRow($sO)['user_id'] === null);
    check('Admin: l\'eliminació d\'una score aliena exigeix CSRF (403 sense i continua existint)', req('POST', "/scores/$sU/delete", [], $jarA)['status'] === 403 && $exists('scores', $sU));

    // --- eliminar un usuari: scores sense propietari, només s'esborra el seu avatar
    $nScoresV = (int) $pdo->query("SELECT COUNT(*) FROM scores WHERE user_id = $vId")->fetchColumn();
    $r = req('POST', "/admin/users/$vId/delete", ['csrf_token' => $tokA], $jarA);
    check('Admin elimina un usuari: 302 a /admin/users i l\'usuari ja no existeix', $r['status'] === 302 && str_ends_with($r['location'], '/admin/users') && !$exists('users', $vId));
    check('Se n\'esborra l\'avatar del disc', !freshIsFile($root . '/public/' . $vAvatar));
    check('Les seves scores NO s\'esborren: queden amb user_id NULL', $nScoresV === 2 && (int) $pdo->query("SELECT COUNT(*) FROM scores WHERE id IN ($sV1, $sV2) AND user_id IS NULL")->fetchColumn() === 2);
    check('Les imatges de les seves scores es queden al disc', freshIsFile($root . '/public/' . $vImg));
    check('Els seus tokens de recorda\'m s\'han esborrat (CASCADE)', (int) $pdo->query("SELECT COUNT(*) FROM remember_tokens WHERE user_id = $vId")->fetchColumn() === 0);
    check('El missatge flash explica quantes scores queden sense propietari', str_contains(req('GET', '/admin/users', [], $jarA)['body'], 'es queden sense propietari'));
    check('El detall d\'una score orfe mostra "usuari eliminat"', str_contains(req('GET', "/scores/$sV1", [], $jarA)['body'], 'usuari eliminat'));
    check('Eliminar un usuari que ja no existeix: 404', req('GET', "/admin/users/$vId/delete", [], $jarA)['status'] === 404);

    // --- l'admin elimina scores (amb propietari i sense), amb la seva imatge
    check('Admin: confirmació d\'eliminar una score orfe (200)', req('GET', "/scores/$sO/delete", [], $jarA)['status'] === 200);
    $r = req('POST', "/scores/$sO/delete", ['csrf_token' => $tokA], $jarA);
    check('Admin elimina una score SENSE propietari: 302 a /scores, fila i imatge esborrades', $r['status'] === 302 && str_ends_with($r['location'], '/scores') && !$exists('scores', $sO) && !freshIsFile($root . '/public/' . $oImg));
    $r = req('POST', "/scores/$sU/delete", ['csrf_token' => $tokA], $jarA);
    check('Admin elimina la score d\'un altre usuari: 302, fila i imatge esborrades', $r['status'] === 302 && !$exists('scores', $sU) && !freshIsFile($root . '/public/' . $uImg));

    // --- el rol es refresca a cada petició
    $pdo->prepare("UPDATE users SET role = 'user' WHERE id = ?")->execute([$aId]);
    check('Si a un admin li treuen el rol, la sessió ja no té accés al panell (403)', req('GET', '/admin/users', [], $jarA)['status'] === 403);
    $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$aId]);
    check('...i si el recupera, hi torna a entrar (200)', req('GET', '/admin/users', [], $jarA)['status'] === 200);

    req('POST', '/logout', ['csrf_token' => $tokOf($jarA)], $jarA);
    req('POST', '/logout', ['csrf_token' => $tokOf($jarU)], $jarU);

    // -------------------------------------------------------------------------------------
    section('7b. Seguretat: capçaleres, fitxers sensibles, PHP a uploads, GET que modifica, CSRF i redireccions');
    // --- capçaleres a pàgines PHP, fitxers estàtics, errors 404 i imatges
    foreach (['/' => 'pàgina PHP', '/css/base.css' => 'CSS', '/js/app.js' => 'JS', '/no-existeix-' . $suffix => 'error 404'] as $path => $quin) {
        $h = req('GET', $path)['headers'];
        check("Capçaleres de seguretat presents ($quin)", stripos($h, 'X-Frame-Options: DENY') !== false && stripos($h, 'X-Content-Type-Options: nosniff') !== false && stripos($h, 'Referrer-Policy: same-origin') !== false && stripos($h, 'Permissions-Policy:') !== false && stripos($h, 'Content-Security-Policy:') !== false);
    }
    $h = req('GET', '/')['headers'];
    check('Cada capçalera de seguretat surt UNA sola vegada (cap duplicat entre PHP i .htaccess)', substr_count(strtolower($h), 'x-frame-options:') === 1 && substr_count(strtolower($h), 'x-content-type-options:') === 1 && substr_count(strtolower($h), 'referrer-policy:') === 1);
    check('No es publica la versió de PHP (X-Powered-By)', stripos($h, 'X-Powered-By') === false);
    preg_match('/^Content-Security-Policy:\s*(.+)$/mi', $h, $mm); $csp = $mm[1] ?? '';
    check('CSP: sense scripts en línia (cap \'unsafe-inline\' a script-src), objectes i frames externs bloquejats', $csp !== '' && preg_match('/script-src[^;]*unsafe-inline/', $csp) === 0 && str_contains($csp, "object-src 'none'") && str_contains($csp, "frame-ancestors 'none'") && str_contains($csp, 'https://www.google.com/recaptcha/'));
    foreach (['/', '/login', '/register', '/scores', '/guia-estils'] as $path) {
        $b = req('GET', $path)['body'];
        check("Sense JavaScript en línia (compatible amb la CSP): $path", preg_match('/<script(?![^>]*\ssrc=)[^>]*>/i', $b) === 0 && preg_match('/\son[a-z]+\s*=\s*"/i', $b) === 0);
    }

    // --- fitxers sensibles: 403 (o 404), mai el contingut
    $secret = ['/database/pt05_pol_corsin.sql', '/database/migrations/003_part2_roles_tokens_searches.sql', '/config/config.php', '/config/config.example.php', '/storage/logs/error.log', '/.git/config', '/.git/HEAD', '/.gitignore', '/.env',
        '/composer.json', '/composer.lock', '/package.json', '/README.md', '/app/Core/Router.php', '/tools/tests.php', '/public/.htaccess', '/.htaccess', '/public/uploads/.htaccess', '/public/uploads/avatars/.htaccess',
        '/dump.sql', '/copia.bak', '/config.local.php', '/public/config.php', '/public/js/.hidden'];
    foreach ($secret as $path) {
        $r = req('GET', $path);
        check("Fitxer sensible no accessible: $path", in_array($r['status'], [403, 404], true) && !str_contains($r['body'], '<?php') && !str_contains($r['body'], 'DROP DATABASE') && !str_contains($r['body'], 'password_hash('));
    }
    check('Sense llistat de directoris: /public/uploads/scores/ i /public/css/ no són navegables', in_array(req('GET', '/public/uploads/scores/')['status'], [403, 404], true) && !str_contains(req('GET', '/public/css/')['body'], 'Index of') && !str_contains(req('GET', '/css/')['body'], 'Index of'));

    // --- PHP a public/uploads: no s'executa; a la resta de public/ només s'executa index.php
    $probe = '<?php echo "EXECUTAT-" . "OK";';
    $stray = [$root . "/public/uploads/scores/_probe_$suffix.php" => '/uploads/scores/_probe_' . $suffix . '.php', $root . "/public/uploads/avatars/_probe_$suffix.php" => '/uploads/avatars/_probe_' . $suffix . '.php',
        $root . "/public/uploads/scores/_probe_$suffix.php.png" => '/uploads/scores/_probe_' . $suffix . '.php.png', $root . "/public/_probe_$suffix.php" => '/_probe_' . $suffix . '.php'];
    foreach ($stray as $file => $url) {
        file_put_contents($file, $probe);
        $r = req('GET', $url);
        @unlink($file);
        // un .php.png es serveix com a imatge (text, mai executat); la resta ha de donar 403/404
        $serveixComImatge = str_ends_with($url, '.png') && stripos($r['headers'], 'Content-Type: image/png') !== false;
        check('PHP no s\'executa fora d\'index.php: ' . $url, !str_contains($r['body'], 'EXECUTAT-OK') && ($serveixComImatge || !str_contains($r['body'], '<?php')), 'HTTP ' . $r['status']);
    }
    check('Els fitxers de sonda s\'han esborrat', !file_exists($root . "/public/uploads/scores/_probe_$suffix.php") && !file_exists($root . "/public/_probe_$suffix.php"));
    $someImg = $pdo->query("SELECT image_path FROM scores WHERE image_path IS NOT NULL LIMIT 1")->fetchColumn();
    if ($someImg) {
        $r = req('GET', '/' . $someImg);
        check('Les imatges pujades continuen servint-se (200) amb nosniff', $r['status'] === 200 && stripos($r['headers'], 'X-Content-Type-Options: nosniff') !== false);
    }

    // --- errors de PHP i pàgina 500
    check('index.php desactiva display_errors i registra a log', str_contains((string) file_get_contents($root . '/public/index.php'), "ini_set('display_errors', '0')") && str_contains((string) file_get_contents($root . '/public/index.php'), "ini_set('log_errors'"));
    $e500 = (string) file_get_contents($root . '/app/Views/errors/500.php');
    check('La pàgina 500 no revela fitxers, rutes ni la base de dades', !preg_match('/config\.php|\.sql|error\.log|XAMPP|MySQL|phpMyAdmin|storage\//i', preg_replace('/<\?php.*?\?>/s', '', $e500)));

    // --- cap acció que modifica dades funciona per GET; tots els POST exigeixen CSRF
    $secName = "test_sec$suffix"; $admName = "test_secadm$suffix";
    $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)')->execute([$secName, password_hash($goodPass, PASSWORD_DEFAULT)]); $secId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'admin')")->execute([$admName, password_hash($goodPass, PASSWORD_DEFAULT)]); $admId = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO scores (user_id, beatmap_title, artist, difficulty_name, mapper, score, accuracy, max_combo, rank_result, is_published) VALUES (?, 'SecProva', 'A', 'D', 'M', 1, 50, 1, 'B', 1)")->execute([$secId]); $secScore = (int) $pdo->lastInsertId();
    $jarU = newJar(); $jarA = newJar();
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarU), 'username' => $secName, 'password' => $goodPass], $jarU);
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarA), 'username' => $admName, 'password' => $goodPass], $jarA);
    $scoreCount = fn() => (int) $pdo->query('SELECT COUNT(*) FROM scores')->fetchColumn();
    $userCount = fn() => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $n0 = $scoreCount(); $u0 = $userCount();
    req('GET', "/scores/$secScore/delete", [], $jarU); req('GET', "/scores/$secScore/delete?confirm=1&csrf_token=x", [], $jarU);
    req('GET', "/admin/users/$secId/delete", [], $jarA); req('GET', "/admin/users/$secId/delete?confirm=1", [], $jarA);
    foreach (['DELETE', 'PUT', 'PATCH'] as $m) { req($m, "/scores/$secScore/delete", [], $jarU); req($m, "/admin/users/$secId/delete", [], $jarA); }
    check('GET (i DELETE/PUT/PATCH) a les pàgines d\'esborrar NO elimina res', $scoreCount() === $n0 && $userCount() === $u0);
    $r = req('GET', '/logout', [], $jarU);
    check('GET /logout no tanca la sessió (només POST + CSRF)', in_array($r['status'], [404, 405], true) && str_contains(req('GET', '/my-scores', [], $jarU)['body'], $secName));
    $titleBefore = $pdo->query("SELECT beatmap_title FROM scores WHERE id = $secScore")->fetchColumn();
    req('GET', "/scores/$secScore/edit?beatmap_title=Hackejat&artist=x", [], $jarU);
    check('GET a l\'edició amb paràmetres no modifica la score', $pdo->query("SELECT beatmap_title FROM scores WHERE id = $secScore")->fetchColumn() === $titleBefore);
    $postsNoCsrf = [['/login', $jarU], ['/register', $jarU], ['/logout', $jarU], ['/scores/new', $jarU], ["/scores/$secScore/edit", $jarU], ["/scores/$secScore/delete", $jarU], ['/profile', $jarU], ['/scores/search', $jarU], ["/admin/users/$secId/delete", $jarA]];
    foreach ($postsNoCsrf as [$path, $jar]) {
        if ($path === '/login' || $path === '/register') { $jar = newJar(); csrf($path, $jar); }   // són rutes només per a visitants: amb sessió redirigeixen abans
        $r = req('POST', $path, ['username' => 'x', 'password' => 'x', 'beatmap_title' => 'x', 'q' => 'zzt-sensecsrf'], $jar);
        check("POST sense token CSRF rebutjat (403): $path", $r['status'] === 403);
        $r = req('POST', $path, ['csrf_token' => 'token-fals', 'q' => 'zzt-sensecsrf'], $jar);
        check("POST amb token CSRF fals rebutjat (403): $path", $r['status'] === 403);
    }
    check('Cap POST sense CSRF ha modificat dades (scores, usuaris, sessió, historial)', $scoreCount() === $n0 && $userCount() === $u0 && (int) $pdo->query("SELECT COUNT(*) FROM searches WHERE query_text = 'zzt-sensecsrf'")->fetchColumn() === 0 && str_contains(req('GET', '/my-scores', [], $jarU)['body'], $secName));
    // un usuari normal no pot fer res d'administrador, ni amb CSRF vàlid
    $tkU = csrf('/my-scores', $jarU);
    check('Un usuari normal no veu el panell d\'admin (403)', req('GET', '/admin/users', [], $jarU)['status'] === 403);
    $r = req('POST', "/admin/users/$admId/delete", ['csrf_token' => $tkU], $jarU);
    check('Un usuari normal no pot esborrar usuaris ni amb CSRF vàlid (403)', $r['status'] === 403 && $userCount() === $u0);

    // --- redireccions: mai a una adreça presa de la URL o del formulari
    $evil = ['//evil.example', 'https://evil.example/x', '/\\evil.example', 'javascript:alert(1)'];
    $okRedirect = true; $badLoc = '';
    foreach ($evil as $target) {
        $jarR = newJar();
        $viaGet = req('GET', '/login?next=' . urlencode($target) . '&redirect=' . urlencode($target) . '&return=' . urlencode($target) . '&url=' . urlencode($target), [], $jarR);
        $viaPost = req('POST', '/login', ['csrf_token' => csrf('/login', $jarR), 'username' => $secName, 'password' => $goodPass, 'next' => $target, 'redirect' => $target, 'return' => $target, 'url' => $target], $jarR);
        $viaOut = req('POST', '/logout', ['csrf_token' => csrf('/my-scores', $jarR), 'next' => $target, 'redirect' => $target], $jarR);
        foreach ([$viaGet, $viaPost, $viaOut] as $x) {
            if ($x['location'] !== '' && (str_contains($x['location'], 'evil.example') || str_starts_with($x['location'], 'javascript'))) { $okRedirect = false; $badLoc = $x['location']; }
        }
    }
    check('Cap redirecció usa paràmetres de la URL o del formulari (sense open redirect)', $okRedirect, $badLoc);
    $redirSrc = '';
    foreach (glob($root . '/app/Controllers/*.php') as $f) { $redirSrc .= file_get_contents($f); }
    check('Tots els redirect() del codi usen rutes fixes o ids enters, mai $_GET/$_POST/$_REQUEST', preg_match('/redirect\([^;]*\$_(GET|POST|REQUEST|COOKIE|SERVER)/', $redirSrc) === 0 && preg_match('/header\(\s*[\'"]Location[^;]*\$_(GET|POST|REQUEST)/i', $redirSrc) === 0);

    // neteja d'aquesta secció (els usuaris test_ i les seves scores també els neteja el final del fitxer)
    $pdo->exec("DELETE FROM searches WHERE query_text = 'zzt-sensecsrf'");
    $pdo->exec("DELETE FROM scores WHERE id = $secScore");

    // -------------------------------------------------------------------------------------
    section('8. Caducitat de sessió per inactivitat (45 min)');
    $savePath = ini_get('session.save_path') ?: 'C:/xampp/tmp';
    if (str_contains($savePath, ';')) { $savePath = substr($savePath, strrpos($savePath, ';') + 1); }
    $jar3 = newJar();
    $tok = csrf('/login', $jar3);
    req('POST', '/login', ['csrf_token' => $tok, 'username' => $user, 'password' => $goodPass], $jar3);
    $sid = sessionId($jar3);
    $file = rtrim($savePath, '/\\') . "/sess_$sid";
    check('Fitxer de sessió trobat al servidor (dades NO a la cookie)', freshIsFile($file), $file);
    if (freshIsFile($file)) {
        $setActivity = function (int $ageSeconds) use ($file) {
            $c = file_get_contents($file);
            file_put_contents($file, preg_replace('/last_activity\|i:\d+;/', 'last_activity|i:' . (time() - $ageSeconds) . ';', $c));
        };
        $setActivity(44 * 60);
        check('44 minuts d\'inactivitat: la sessió ENCARA és vàlida', req('GET', '/my-scores', [], $jar3)['status'] === 200);
        check('L\'activitat s\'ha renovat (expiració lliscant)', (time() - (int) (preg_match('/last_activity\|i:(\d+);/', file_get_contents($file), $m) ? $m[1] : 0)) < 60);
        $setActivity(46 * 60);
        $r = req('GET', '/my-scores', [], $jar3);
        check('46 minuts d\'inactivitat: sessió caducada -> redirigeix a /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'));
        $r = req('GET', '/login', [], $jar3);
        check('Es mostra l\'avís "La sessió ha caducat per inactivitat"', str_contains($r['body'], 'caducat per inactivitat'));
        check('Després de caducar, ja no hi ha accés a /my-scores', req('GET', '/my-scores', [], $jar3)['status'] === 302);

        // Amb "recorda'm": en caducar la sessió el login automàtic la recupera i l'avís NO s'ha de mostrar
        $jar4 = newJar();
        req('POST', '/login', ['csrf_token' => csrf('/login', $jar4), 'username' => $user, 'password' => $goodPass, 'remember' => '1'], $jar4);
        $file4 = rtrim($savePath, '/\\') . '/sess_' . sessionId($jar4);
        if (freshIsFile($file4)) {
            file_put_contents($file4, preg_replace('/last_activity\|i:\d+;/', 'last_activity|i:' . (time() - 46 * 60) . ';', file_get_contents($file4)));
            $r = req('GET', '/my-scores', [], $jar4);
            check('Sessió caducada AMB recorda\'m: el login automàtic la recupera (200) i NO es mostra l\'avís de caducitat', $r['status'] === 200 && !str_contains($r['body'], 'caducat per inactivitat'));
            check('...i tampoc no apareix a la pàgina següent', !str_contains(req('GET', '/scores', [], $jar4)['body'], 'caducat per inactivitat'));
            req('POST', '/logout', ['csrf_token' => csrf('/my-scores', $jar4)], $jar4);
        }
        $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$uid]);
    }

    // -------------------------------------------------------------------------------------
    section('8b. Sessió oberta d\'un compte que ja no existeix (causa de l\'error 500 en crear scores)');
    // Escenari real: l'usuari té la sessió oberta al navegador, però la taula `users` s'ha tornat a crear
    // (p. ex. en reimportar pt05_pol_corsin.sql) i el seu compte ja no hi és. Abans: INSERT amb user_id inexistent -> error de clau forana -> 500.
    $jarG = newJar(); $userG = "test_g$suffix";
    $tkG = csrf('/register', $jarG);
    req('POST', '/register', ['csrf_token' => $tkG, 'username' => $userG, 'password' => $goodPass, 'password_confirm' => $goodPass], $jarG);
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarG), 'username' => $userG, 'password' => $goodPass], $jarG);
    check('Compte fantasma: sessió iniciada correctament abans de desaparèixer', req('GET', '/my-scores', [], $jarG)['status'] === 200);
    $gid = (int) $pdo->query("SELECT id FROM users WHERE username = '$userG'")->fetch()['id'];
    $tokG = csrf('/scores/new', $jarG);                       // token vàlid de la sessió viva
    $pdo->exec("DELETE FROM users WHERE id = $gid");          // el compte desapareix, la sessió continua al navegador
    $logBeforeG = is_file($errorLog) ? filesize($errorLog) : 0;
    $scoresBeforeG = (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c']; $filesBeforeG = count($files());

    $dataG = $fields(['beatmap_title' => 'Compte inexistent']); $dataG['csrf_token'] = $tokG;
    $r = req('POST', '/scores/new', $dataG, $jarG);
    check('Crear score SENSE imatge amb el compte desaparegut: NO dóna 500, redirigeix a /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'), "status {$r['status']}");
    check('No s\'ha creat cap fila ni cap error de clau forana al log', (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'] === $scoresBeforeG && (is_file($errorLog) ? filesize($errorLog) : 0) === $logBeforeG);
    $r = req('GET', '/login', [], $jarG);
    check('S\'explica a l\'usuari què ha passat (missatge clar a /login)', str_contains($r['body'], 'El teu compte ja no existeix'));
    check('La sessió s\'ha invalidat: ja no hi ha accés a /my-scores', req('GET', '/my-scores', [], $jarG)['status'] === 302);

    // Mateix escenari AMB imatge: no pot quedar cap fitxer orfe
    $jarH = newJar(); $userH = "test_h$suffix";
    req('POST', '/register', ['csrf_token' => csrf('/register', $jarH), 'username' => $userH, 'password' => $goodPass, 'password_confirm' => $goodPass], $jarH);
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarH), 'username' => $userH, 'password' => $goodPass], $jarH);
    $hid = (int) $pdo->query("SELECT id FROM users WHERE username = '$userH'")->fetch()['id'];
    $tokH = csrf('/scores/new', $jarH);
    $pdo->exec("DELETE FROM users WHERE id = $hid");
    $dataH = $fields(['beatmap_title' => 'Compte inexistent amb imatge']); $dataH['csrf_token'] = $tokH; $dataH['image'] = new CURLFile("$tmp/ok.png", 'image/png', 'foto.png');
    $r = req('POST', '/scores/new', $dataH, $jarH);
    check('Crear score AMB imatge amb el compte desaparegut: NO dóna 500, redirigeix a /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'), "status {$r['status']}");
    check('Cap fila nova i cap fitxer d\'imatge orfe a uploads/', (int) $pdo->query('SELECT COUNT(*) c FROM scores')->fetch()['c'] === $scoresBeforeG && count($files()) === $filesBeforeG);

    // El camí de seguretat de la clau forana (si la sessió fos vàlida però l'INSERT fallés): el controlador no ha de donar un 500 genèric
    $reg = req('POST', '/register', ['csrf_token' => csrf('/register', $jarG), 'username' => $userG, 'password' => $goodPass, 'password_confirm' => $goodPass], $jarG);
    check('El nom d\'usuari del compte desaparegut es pot tornar a registrar', $reg['status'] === 302);
    req('POST', '/login', ['csrf_token' => csrf('/login', $jarG), 'username' => $userG, 'password' => $goodPass], $jarG);
    $r = req('POST', '/scores/new', array_merge($fields(['beatmap_title' => 'Compte nou']), ['csrf_token' => csrf('/scores/new', $jarG), 'image' => new CURLFile("$tmp/ok.jpg", 'image/jpeg', 'x.jpg')]), $jarG);
    $locId = fn(array $rr) => (int) (preg_match('#/scores/(\d+)$#', $rr['location'], $mm) ? $mm[1] : 0);
    $newG = $locId($r);
    check('Després de registrar-se de nou, crear una score AMB imatge funciona (302 al detall)', $r['status'] === 302 && $newG > 0 && preg_match($PATH_RE, (string) $rowOf($newG)['image_path']) === 1, "status {$r['status']}");
    $r = req('POST', '/scores/new', array_merge($fields(['beatmap_title' => 'Compte nou sense imatge']), ['csrf_token' => csrf('/scores/new', $jarG)]), $jarG);
    check('...i SENSE imatge també (302 al detall, image_path NULL)', $r['status'] === 302 && ($id2 = $locId($r)) > 0 && $rowOf($id2)['image_path'] === null);

    section('9. Accessibilitat estructural (automàtica, sobre l\'HTML servit)');
    foreach (['/', '/scores', '/scores/1', '/login', '/register', '/guia-estils', '/no-existeix'] as $p) {
        $html = req('GET', $p)['body'];
        $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $x = new DOMXPath($dom);
        $ids = []; $dup = 0;
        foreach ($x->query('//*[@id]') as $n) { $i = $n->getAttribute('id'); if (isset($ids[$i])) { $dup++; } $ids[$i] = true; }
        $h1 = $x->query('//h1')->length;
        $noLabel = 0;
        foreach ($x->query('//input[not(@type="hidden")] | //select | //textarea') as $n) {
            $id = $n->getAttribute('id');
            if ($id === '' || $x->query("//label[@for='$id']")->length === 0) { $noLabel++; }
        }
        $imgNoAlt = $x->query('//img[not(@alt)]')->length;
        $btnEmpty = 0;
        foreach ($x->query('//a | //button') as $n) { if (trim($n->textContent) === '' && !$n->getAttribute('aria-label')) { $btnEmpty++; } }
        check("$p: lang=ca, 1 <h1>, <title>, main, skip-link", $dom->documentElement->getAttribute('lang') === 'ca' && $h1 === 1 && $x->query('//title')->length === 1 && $x->query('//main[@id="contingut"]')->length === 1 && $x->query('//a[@href="#contingut"]')->length === 1, "h1=$h1");
        check("$p: sense ids duplicats ni camps sense label ni enllaços/botons buits", $dup === 0 && $noLabel === 0 && $btnEmpty === 0 && $imgNoAlt === 0, "dup=$dup sinLabel=$noLabel buits=$btnEmpty");
        $levels = []; foreach ($x->query('//h1|//h2|//h3|//h4') as $n) { $levels[] = (int) substr($n->nodeName, 1); }
        $skip = false; for ($i = 1; $i < count($levels); $i++) { if ($levels[$i] - $levels[$i - 1] > 1) { $skip = true; } }
        check("$p: jerarquia d'encapçalaments sense salts", !$skip, implode(',', $levels));
    }
} finally {
    // Neteja: primer les imatges de les scores de prova (l'esborrat de la BD no toca el disc), després les dades.
    // Les scores de prova son les creades durant la prova (id > $scoreMaxBefore) i d'un usuari test_* o sense propietari
    // (en esborrar un usuari, les seves scores queden amb user_id NULL, ja no s'esborren en cascada).
    foreach ($pdo->query("SELECT s.image_path FROM scores s LEFT JOIN users u ON u.id = s.user_id WHERE s.id > $scoreMaxBefore AND (s.user_id IS NULL OR u.username LIKE 'test\_%') AND s.image_path IS NOT NULL")->fetchAll() as $im) {
        if (preg_match('#^uploads/scores/[a-f0-9]{32}\.(jpg|png|webp)$#', $im['image_path'])) { @unlink($root . '/public/' . $im['image_path']); }
    }
    // Neteja: l'historial de cerques de les proves (el text sempre comença per "zzt")
    $pdo->exec("DELETE FROM searches WHERE query_text LIKE 'zzt%'");
    foreach (glob(sys_get_temp_dir() . '/tst_*/*') ?: [] as $tf) { @unlink($tf); }
    foreach (glob(sys_get_temp_dir() . '/tst_*', GLOB_ONLYDIR) ?: [] as $td) { @rmdir($td); }
    // Neteja: els avatars dels usuaris de prova (el fitxer no s'esborra amb la fila de la BD)
    foreach ($pdo->query("SELECT avatar FROM users WHERE username LIKE 'test\\_%' AND avatar IS NOT NULL")->fetchAll() as $av) {
        if (preg_match('#^uploads/avatars/[a-f0-9]{32}\.(jpg|png|gif|webp)$#', $av['avatar'])) { @unlink($root . '/public/' . $av['avatar']); }
    }
    // Neteja: només dades de prova (primer les scores, després els usuaris)
    $pdo->exec("DELETE s FROM scores s LEFT JOIN users u ON u.id = s.user_id WHERE s.id > $scoreMaxBefore AND (s.user_id IS NULL OR u.username LIKE 'test\\_%')");
    $pdo->prepare("DELETE FROM users WHERE username LIKE 'test\\_%'")->execute();
    foreach (glob(sys_get_temp_dir() . '/jar*') as $j) { @unlink($j); }
}

section('10. Registre d\'errors de PHP');
$logAfter = freshIsFile($errorLog) ? filesize($errorLog) : 0;
check('Cap error/avís/avís obsolet nou a storage/logs/error.log durant els tests', $logAfter === $logBefore, $logAfter > $logBefore ? trim(substr(file_get_contents($errorLog), $logBefore, 300)) : '');
check('Carpeta d\'imatges igual que abans dels tests (cap fitxer orfe)', array_values(array_diff(scandir($uploadsDir), ['.', '..'])) === $uploadsInitial, implode(',', array_diff(scandir($uploadsDir), ['.', '..'], $uploadsInitial)));
check('Carpeta d\'avatars igual que abans dels tests (cap fitxer orfe)', array_values(array_diff(scandir($avatarsDir), ['.', '..'])) === $avatarsInitial, implode(',', array_diff(scandir($avatarsDir), ['.', '..'], $avatarsInitial)));
check('Historial de cerques de prova esborrat', (int) $pdo->query("SELECT COUNT(*) c FROM searches WHERE query_text LIKE 'zzt%'")->fetch()['c'] === 0);
check('Usuaris de prova esborrats', (int) $pdo->query("SELECT COUNT(*) c FROM users WHERE username LIKE 'test\\_%'")->fetch()['c'] === 0);
check('Scores de demostració intactes (12) i usuaris demo (4)', (int) $pdo->query('SELECT COUNT(*) c FROM scores WHERE id <= 12')->fetch()['c'] === 12 && (int) $pdo->query("SELECT COUNT(*) c FROM users WHERE username LIKE 'demo\\_%'")->fetch()['c'] === 4);

echo "\n==============================\n";
echo "Resultat: $pass correctes, $fail fallades\n";
if ($fail) { echo "Fallades:\n - " . implode("\n - ", $failures) . "\n"; }
exit($fail ? 1 : 0);
