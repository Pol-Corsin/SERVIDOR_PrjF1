<?php
/**
 * Funcions de la cerca del llistat de scores: neteja del text, URL del llistat i historial de cerques.
 */

const SEARCH_MAX_LENGTH = 100;     // coincideix amb searches.query_text VARCHAR(100)
const SEARCH_RECENT = 5;           // quantes cerques recents es mostren

/** Text de cerca net: sense caràcters de control, espais repetits ni espais als costats, i com a màxim 100 caràcters. */
function cleanSearchTerm(mixed $raw): string
{
    if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
        return '';
    }
    $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $raw);
    $text = preg_replace('/\s+/u', ' ', (string) $text);
    return mb_substr(trim((string) $text), 0, SEARCH_MAX_LENGTH);
}

/**
 * URL del llistat conservant cerca, ordre, direcció, filtre i mida de pàgina (valors ja validats).
 * Els valors per defecte no s'escriuen a la URL.
 */
function scoresListUrl(string $sort, ?string $dir, ?string $rank, int $perPage, int $page = 1, string $q = ''): string
{
    $query = [];
    if ($q !== '') { $query['q'] = $q; }
    if ($sort !== 'recent') { $query['sort'] = $sort; }
    // la direcció només s'escriu si no és la per defecte d'aquest ordre
    if ($dir !== null && $dir !== Score::SORTS[$sort]['dir']) { $query['dir'] = $dir; }
    if ($rank !== null) { $query['rank'] = $rank; }
    if ($perPage !== Score::DEFAULT_PER_PAGE) { $query['per_page'] = $perPage; }
    if ($page > 1) { $query['page'] = $page; }
    return url('/scores') . ($query ? '?' . http_build_query($query) : '');
}

/**
 * Desa la cerca a l'historial, tret que sigui buida o la mateixa que l'última que s'ha desat en aquesta sessió.
 * (Es compara amb la sessió i no amb la BD perquè també serveix per a visitants sense compte.)
 * Retorna true si s'ha desat.
 */
function saveSearchIfNew(string $term): bool
{
    $term = cleanSearchTerm($term);
    if ($term === '' || mb_strtolower($term) === mb_strtolower((string) ($_SESSION['last_search'] ?? ''))) {
        return false;
    }
    Search::create(currentUserId(), $term);
    $_SESSION['last_search'] = $term;
    return true;
}

/**
 * Les últimes cerques que es mostren sota la barra. Per mantenir-ho simple, només n'hi ha per als usuaris
 * amb sessió; els visitants no veuen historial (les seves cerques es desen igualment, sense user_id).
 */
function recentSearches(): array
{
    return isLoggedIn() ? Search::recentByUser((int) currentUserId(), SEARCH_RECENT) : [];
}
