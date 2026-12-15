<?php
/**
 * Avatar d'un usuari: la seva imatge o, si no en té, un quadrat de color amb la inicial (sense fitxers externs).
 * Entrada: $avatarName (nom d'usuari o null), $avatarPath (ruta de la BD o null),
 *          opcionals: $avatarTag ('span' per defecte, o 'p'), $avatarSize ('sm' per defecte, o 'lg').
 * Sempre és decoratiu (el nom ja apareix com a text al costat).
 */
$avatarTag = $avatarTag ?? 'span';
$avatarSize = $avatarSize ?? 'sm';
$avatarName = (string) ($avatarName ?? '');
$avatarImage = avatarUrl($avatarPath ?? null);
$avatarClass = 'avatar avatar--' . $avatarSize;
$avatarPx = $avatarSize === 'lg' ? 80 : 36;
?>
<?php if ($avatarImage !== null): ?>
    <img class="<?= e($avatarClass) ?> avatar--img" src="<?= e($avatarImage) ?>" alt="" width="<?= e($avatarPx) ?>" height="<?= e($avatarPx) ?>" loading="lazy">
<?php else: ?>
    <<?= $avatarTag ?> class="<?= e($avatarClass) ?> tone-<?= e(avatarTone($avatarName)) ?>" aria-hidden="true"><?= $avatarName !== '' ? e(mb_strtoupper(mb_substr($avatarName, 0, 1))) : '?' ?></<?= $avatarTag ?>>
<?php endif; ?>
<?php unset($avatarTag, $avatarSize, $avatarName, $avatarPath, $avatarImage, $avatarClass, $avatarPx); ?>
