<div class="page page--form">
    <h1>El meu perfil</h1>
    <p class="lead">Canvia el nom d'usuari, la contrasenya o l'avatar. Deixa la contrasenya en blanc per mantenir l'actual.</p>

    <?php require ROOT_PATH . '/app/Views/partials/error-summary.php'; ?>
    <?php if (!empty($formError)): ?>
        <?php $type = 'error'; $heading = $formError; $alertId = 'resum-errors'; require ROOT_PATH . '/app/Views/partials/alert.php'; ?>
    <?php endif; ?>

    <form class="panel" method="post" action="<?= e(url('/profile')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrfField() ?>

        <fieldset>
            <legend>Dades del compte</legend>
            <?php
            $id = 'username'; $label = 'Nom d\'usuari'; $required = true; $autocomplete = 'username'; $maxlength = 20;
            $hint = 'Entre 3 i 20 caràcters: lletres sense accents, números i guió baix.';
            $value = $values['username'] ?? ''; $error = $errors['username'] ?? null;
            require ROOT_PATH . '/app/Views/partials/field.php';
            ?>
        </fieldset>

        <fieldset>
            <legend>Avatar</legend>
            <?php
            $avatarImageUrl = avatarUrl($avatarPath);
            $avatarError = $errors['avatar'] ?? null;
            $avatarDescribed = trim('avatar-hint' . ($avatarError ? ' avatar-error' : ''));
            ?>
            <div class="field">
                <div class="avatar-current">
                    <?php $avatarName = $profileName; $avatarSize = 'lg'; require ROOT_PATH . '/app/Views/partials/avatar.php'; ?>
                    <p class="muted"><?= $avatarImageUrl !== null ? 'Avatar actual' : 'Encara no tens avatar: es mostra la inicial del teu nom.' ?></p>
                </div>
                <label for="avatar">Puja un avatar nou <span class="req">(opcional)</span></label>
                <p class="hint" id="avatar-hint">JPG, PNG, GIF o WebP, de màxim 2 MB.</p>
                <input class="input" type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="<?= e($avatarDescribed) ?>"<?= $avatarError ? ' aria-invalid="true"' : '' ?>>
                <?php if ($avatarError): ?><p class="field-error" id="avatar-error"><?= e($avatarError) ?></p><?php endif; ?>
            </div>
            <?php if ($avatarImageUrl !== null): ?>
                <div class="check">
                    <input type="checkbox" id="remove_avatar" name="remove_avatar" value="1"<?= !empty($_POST['remove_avatar']) ? ' checked' : '' ?>>
                    <label for="remove_avatar">Elimina l'avatar actual</label>
                </div>
            <?php endif; ?>
        </fieldset>

        <fieldset>
            <legend>Canvia la contrasenya <span class="req">(opcional)</span></legend>
            <?php
            $id = 'current_password'; $label = 'Contrasenya actual'; $type = 'password'; $autocomplete = 'current-password';
            $hint = 'Només cal si vols canviar la contrasenya.'; $required = false; $maxlength = null;
            $error = $errors['current_password'] ?? null;
            require ROOT_PATH . '/app/Views/partials/field.php';

            $id = 'password'; $label = 'Contrasenya nova'; $type = 'password'; $autocomplete = 'new-password';
            $hint = 'Almenys 8 caràcters, amb una majúscula, una minúscula i un número.';
            $error = $errors['password'] ?? null;
            require ROOT_PATH . '/app/Views/partials/field.php';

            $id = 'password_confirm'; $label = 'Repeteix la contrasenya nova'; $type = 'password'; $autocomplete = 'new-password';
            $hint = null;
            $error = $errors['password_confirm'] ?? null;
            require ROOT_PATH . '/app/Views/partials/field.php';
            ?>
        </fieldset>

        <button class="btn btn--primary" type="submit">Desa els canvis</button>
    </form>
</div>
<?php unset($avatarImageUrl, $avatarError, $avatarDescribed); ?>
