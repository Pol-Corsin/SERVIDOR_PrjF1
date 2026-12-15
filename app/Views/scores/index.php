<div class="page">
    <div class="page-head">
        <h1>Totes les scores</h1>
        <p class="lead">Partides publicades pels jugadors.</p>
    </div>

    <?php
    // els valors per defecte no es posen als camps ocults: aixi la URL queda neta
    $hidden = [];
    if ($sort !== 'recent') { $hidden['sort'] = $sort; }
    if ($dir !== null && $dir !== Score::SORTS[$sort]['dir']) { $hidden['dir'] = $dir; }
    if ($rank !== null) { $hidden['rank'] = $rank; }
    if ($perPage !== Score::DEFAULT_PER_PAGE) { $hidden['per_page'] = $perPage; }
    ?>
    <!-- Cerca. Sense JavaScript funciona amb Enter (GET normal). Amb JavaScript, app.js cerca mentre s'escriu
         (data-search-url) i desa la cerca quan s'ha deixat d'escriure (data-save-url, amb el token CSRF). -->
    <form class="search" method="get" action="<?= e(url('/scores')) ?>" role="search"
          data-search-form data-search-url="<?= e(url('/scores/search')) ?>" data-save-url="<?= e(url('/scores/search')) ?>" data-csrf="<?= e(csrfToken()) ?>">
        <label for="q">Cerca per títol, artista o mapper</label>
        <div class="search__row">
            <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="<?= e(SEARCH_MAX_LENGTH) ?>" autocomplete="off" aria-controls="resultats">
            <?php foreach ($hidden as $name => $value): ?>
                <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
            <?php endforeach; ?>
            <button class="btn btn--primary" type="submit" name="s" value="1">Cerca</button>
        </div>
    </form>
    <p class="visually-hidden" role="status" data-search-status></p>

    <div class="search-recent" data-recent-searches>
        <?php require ROOT_PATH . '/app/Views/partials/recent-searches.php'; ?>
    </div>

    <div id="resultats" data-results>
        <?php require ROOT_PATH . '/app/Views/partials/score-results.php'; ?>
    </div>
</div>
