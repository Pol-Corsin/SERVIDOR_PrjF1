<?php
/**
 * Resultat del llistat de scores: filtres (ordre, direcció, rang, mida), resum, targetes i paginació.
 * El fan servir la pàgina /scores i el fragment que demana el JS amb fetch (/scores/search): així tots dos són idèntics.
 * Entrada: $scores, $total, $page, $pages, $perPage, $sort, $dir, $rank, $q (valors ja validats al controlador).
 * Els enllaços conserven la cerca, l'ordre, la direcció, el filtre i la mida. Canviar-ne un torna a la pàgina 1.
 */
$listUrl = fn(string $newSort, ?string $newDir, ?string $newRank, int $newPerPage, int $newPage = 1): string
    => scoresListUrl($newSort, $newDir, $newRank, $newPerPage, $newPage, $q);
$pageUrl = fn(int $n): string => $listUrl($sort, $dir, $rank, $perPage, $n);
$effectiveDir = Score::effectiveDir($sort, $dir);
$from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
$to = min($total, $page * $perPage);
?>
<div class="toolbar">
    <div>
        <p id="lbl-ordre">Ordena per</p>
        <ul class="chips" aria-labelledby="lbl-ordre">
            <?php foreach (Score::SORTS as $key => $opt): ?>
                <li><a class="chip" href="<?= e($listUrl($key, $dir, $rank, $perPage)) ?>"<?= $sort === $key ? ' aria-current="true"' : '' ?>><?= e($opt['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div>
        <p id="lbl-direccio">Direcció</p>
        <ul class="chips" aria-labelledby="lbl-direccio">
            <?php foreach (Score::DIRS as $d => $dLabel): ?>
                <li><a class="chip" href="<?= e($listUrl($sort, $d, $rank, $perPage)) ?>"<?= $effectiveDir === $d ? ' aria-current="true"' : '' ?>><?= e($dLabel) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div>
        <p id="lbl-rang">Filtra per rang</p>
        <ul class="chips" aria-labelledby="lbl-rang">
            <li><a class="chip" href="<?= e($listUrl($sort, $dir, null, $perPage)) ?>"<?= $rank === null ? ' aria-current="true"' : '' ?>>Tots</a></li>
            <?php foreach (Score::RANKS as $r): ?>
                <li><a class="chip" href="<?= e($listUrl($sort, $dir, $r, $perPage)) ?>"<?= $rank === $r ? ' aria-current="true"' : '' ?>><?= e($r) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <div>
        <p id="lbl-mida">Scores per pàgina</p>
        <ul class="chips" aria-labelledby="lbl-mida">
            <?php foreach (Score::PAGE_SIZES as $size): ?>
                <li><a class="chip" href="<?= e($listUrl($sort, $dir, $rank, $size)) ?>"<?= $perPage === $size ? ' aria-current="true"' : '' ?>><?= e($size) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<p class="muted" data-summary>
    <?php if ($total === 0): ?>
        0 scores<?= $q !== '' ? ' per «' . e($q) . '»' : '' ?><?= $rank !== null ? ' amb rang ' . e($rank) : '' ?>.
    <?php else: ?>
        Mostrant <?= e($from) ?>–<?= e($to) ?> de <?= e($total) ?> <?= $total === 1 ? 'score' : 'scores' ?><?= $q !== '' ? ' per «' . e($q) . '»' : '' ?><?= $rank !== null ? ' amb rang ' . e($rank) : '' ?>.
    <?php endif; ?>
</p>

<?php if (empty($scores)): ?>
    <?php
    if ($q !== '') {
        $heading = 'Cap resultat per «' . $q . '»';
        $message = 'Prova amb una altra paraula (títol, artista o mapper) o torna a veure-les totes.';
    } else {
        $heading = 'No hi ha scores amb aquest filtre';
        $message = 'Prova un altre rang o torna a veure-les totes.';
    }
    $actionHref = url('/scores');
    $actionLabel = 'Mostra totes les scores';
    require ROOT_PATH . '/app/Views/partials/empty-state.php';
    ?>
<?php else: ?>
    <ul class="score-list">
        <?php foreach ($scores as $score): ?>
            <li><?php require ROOT_PATH . '/app/Views/partials/score-card.php'; ?></li>
        <?php endforeach; ?>
    </ul>
    <?php require ROOT_PATH . '/app/Views/partials/pager.php'; ?>
<?php endif; ?>
<?php unset($listUrl, $pageUrl, $effectiveDir, $from, $to); ?>
