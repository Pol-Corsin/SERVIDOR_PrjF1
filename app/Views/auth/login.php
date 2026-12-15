<div class="container auth">
    <div class="narrow">
        <h1>Inicia sessió</h1>
        <p class="lead">Accedeix al teu compte per editar les teves scores.</p>

        <?php if (!empty($error)): ?>
            <?php $type = 'error'; $heading = $error; $alertId = 'resum-errors'; require ROOT_PATH . '/app/Views/partials/alert.php'; ?>
        <?php endif; ?>

        <form class="panel" method="post" action="<?= e(url('/login')) ?>">
            <?= csrfField() ?>
            <?php
            $id = 'username'; $label = 'Nom d\'usuari'; $required = true; $autocomplete = 'username'; $value = $values['username'] ?? '';
            require ROOT_PATH . '/app/Views/partials/field.php';

            $id = 'password'; $label = 'Contrasenya'; $type = 'password'; $required = true; $autocomplete = 'current-password';
            require ROOT_PATH . '/app/Views/partials/field.php';
            ?>
            <div class="check">
                <input type="checkbox" id="remember" name="remember" value="1" aria-describedby="remember-hint">
                <div>
                    <label for="remember">Recorda'm</label>
                    <p class="hint" id="remember-hint">Mantindrà la sessió oberta en aquest navegador durant 30 dies.</p>
                </div>
            </div>
            <?php if (!empty($siteKey)): ?>
                <?php // despres de 3 intents fallits: recaptcha v2 (necessita JavaScript) ?>
                <div class="field">
                    <p id="captcha-label">Verificació de seguretat</p>
                    <div class="g-recaptcha" data-sitekey="<?= e($siteKey) ?>" aria-labelledby="captcha-label"></div>
                </div>
                <script src="https://www.google.com/recaptcha/api.js" async defer></script>
            <?php endif; ?>
            <button class="btn btn--primary btn--block" type="submit">Inicia sessió</button>
            <p class="form-footer">Encara no tens compte? <a href="<?= e(url('/register')) ?>">Registra't</a></p>
        </form>
    </div>
</div>
