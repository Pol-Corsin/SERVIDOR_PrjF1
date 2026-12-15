<?php
// Capçalera comuna. Marca la pàgina actual amb aria-current="page".
$current = requestPath();
$isActive = fn(string $path): bool => $path === '/'
    ? $current === '/'
    : ($current === $path || str_starts_with($current, $path . '/'));
$links = ['/' => 'Inici', '/scores' => 'Scores'];
if (isLoggedIn()) {
    $links['/my-scores'] = 'Les meves scores';
    $links['/profile'] = 'Perfil';
    if (isAdmin()) {
        $links['/admin/users'] = 'Admin';
    }
}
?>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/')) ?>">
            <!-- Logo propi: un hit circle (anell amb centre) amb la icona de compartir (tres nodes connectats) -->
            <svg class="logo" viewBox="0 0 64 64" aria-hidden="true" focusable="false">
                <circle class="logo__disc" cx="32" cy="32" r="27"/>
                <circle class="logo__ring" cx="32" cy="32" r="27"/>
                <path class="logo__link" d="M22 32 42 20M22 32 42 44"/>
                <circle class="logo__node" cx="22" cy="32" r="6.5"/>
                <circle class="logo__node" cx="42" cy="20" r="6.5"/>
                <circle class="logo__node" cx="42" cy="44" r="6.5"/>
            </svg>
            <span class="brand__name">osu!<span>Scores</span></span>
        </a>

        <button type="button" class="btn btn--sm nav-toggle" aria-expanded="false" aria-controls="menu-principal">
            <span aria-hidden="true">☰</span> <span class="nav-toggle__label">Obre el menú</span>
        </button>

        <div class="nav" id="menu-principal">
            <nav aria-label="Navegació principal">
                <ul class="nav-list">
                    <?php foreach ($links as $path => $label): ?>
                        <li><a href="<?= e(url($path)) ?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?= e($label) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <div class="nav-actions">
                <!-- Conmutador de tema: botó amb aria-pressed (premut = mode fosc). Es mostra només si hi ha JS. -->
                <button type="button" class="btn btn--sm theme-toggle" data-theme-toggle aria-pressed="false" hidden>
                    <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.5 14.5A8.5 8.5 0 0 1 9.5 3.5a8.5 8.5 0 1 0 11 11z" fill="currentColor"/></svg>
                    <span>Mode fosc</span>
                </button>
                <?php if (isLoggedIn()): ?>
                    <span class="who">
                        <?php $avatarName = currentUsername(); $avatarPath = currentAvatar(); require ROOT_PATH . '/app/Views/partials/avatar.php'; ?>
                        <span><span class="visually-hidden">Sessió iniciada com a </span><?= e(currentUsername()) ?></span>
                    </span>
                    <form method="post" action="<?= e(url('/logout')) ?>">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn--sm">Tanca la sessió</button>
                    </form>
                <?php else: ?>
                    <a class="btn btn--sm" href="<?= e(url('/login')) ?>"<?= $isActive('/login') ? ' aria-current="page"' : '' ?>>Inicia sessió</a>
                    <a class="btn btn--sm btn--primary" href="<?= e(url('/register')) ?>"<?= $isActive('/register') ? ' aria-current="page"' : '' ?>>Registra't</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
