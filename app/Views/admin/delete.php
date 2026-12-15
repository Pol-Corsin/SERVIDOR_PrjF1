<div class="page confirm">
    <nav class="breadcrumb" aria-label="Camí de navegació">
        <ol>
            <li><a href="<?= e(url('/admin/users')) ?>">Administració d'usuaris</a></li>
            <li aria-current="page">Elimina</li>
        </ol>
    </nav>

    <h1>Vols eliminar aquest usuari?</h1>
    <?php
    $type = 'error';
    $heading = 'Aquesta acció no es pot desfer.';
    $message = 'L\'usuari «' . $user['username'] . '» s\'eliminarà de manera definitiva. Les seves ' . $scoreCount
        . ' scores no s\'esborren: es queden sense propietari ("usuari eliminat") i només un administrador les podrà gestionar. S\'esborra el seu avatar.';
    require ROOT_PATH . '/app/Views/partials/alert.php';
    ?>

    <p class="who">
        <?php $avatarName = $user['username']; $avatarPath = $user['avatar']; $avatarSize = 'lg'; require ROOT_PATH . '/app/Views/partials/avatar.php'; ?>
        <span><?= e($user['username']) ?></span>
    </p>

    <form method="post" action="<?= e(url('/admin/users/' . (int) $user['id'] . '/delete')) ?>" class="form-actions">
        <?= csrfField() ?>
        <button type="submit" class="btn btn--danger">Sí, elimina l'usuari</button>
        <a class="btn" href="<?= e(url('/admin/users')) ?>">No, torna enrere</a>
    </form>
</div>
