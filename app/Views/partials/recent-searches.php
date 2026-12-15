<?php
/**
 * Últimes cerques de l'usuari, com a enllaços. Entrada: $recent (llista de textos).
 * Els enllaços porten al llistat amb aquesta cerca (amb l'ordre per defecte) i no en desen cap de nova.
 * Només es dibuixa si hi ha cerques.
 */
if (!empty($recent)):
?>
<p id="lbl-recents">Cerques recents</p>
<ul class="chips" aria-labelledby="lbl-recents">
    <?php foreach ($recent as $term): ?>
        <li><a class="chip" href="<?= e(scoresListUrl('recent', null, null, Score::DEFAULT_PER_PAGE, 1, $term)) ?>"><?= e($term) ?></a></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
