<div class="page">
    <div class="page-head">
        <h1>Administració d'usuaris</h1>
        <p class="lead">Llista de tots els comptes. En eliminar un usuari, les seves scores es queden sense propietari.</p>
    </div>

    <p class="muted" role="status"><?= e(count($users)) ?> <?= count($users) === 1 ? 'usuari' : 'usuaris' ?>.</p>

    <div class="table-wrap">
        <table class="table">
            <caption class="visually-hidden">Usuaris registrats</caption>
            <thead>
                <tr>
                    <th scope="col">Usuari</th>
                    <th scope="col">Rol</th>
                    <th scope="col">Alta</th>
                    <th scope="col">Scores</th>
                    <th scope="col">Accions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <th scope="row">
                            <span class="who">
                                <?php $avatarName = $u['username']; $avatarPath = $u['avatar']; require ROOT_PATH . '/app/Views/partials/avatar.php'; ?>
                                <span><?= e($u['username']) ?><?= (int) $u['id'] === currentUserId() ? ' (tu)' : '' ?></span>
                            </span>
                        </th>
                        <td><?= $u['role'] === 'admin' ? 'Administrador' : 'Usuari' ?></td>
                        <td><time datetime="<?= e(date('Y-m-d', strtotime($u['created_at']))) ?>"><?= e(formatDate($u['created_at'])) ?></time></td>
                        <td><?= e($u['score_count']) ?></td>
                        <td>
                            <?php if ($u['role'] !== 'admin' && (int) $u['id'] !== currentUserId()): ?>
                                <a class="btn btn--sm btn--danger" href="<?= e(url('/admin/users/' . (int) $u['id'] . '/delete')) ?>">Elimina <span class="visually-hidden">l'usuari <?= e($u['username']) ?></span></a>
                            <?php else: ?>
                                <span class="muted">No es pot eliminar</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
