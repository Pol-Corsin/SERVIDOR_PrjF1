<?php
/**
 * Controlador del perfil: l'usuari edita el seu nom d'usuari, la contrasenya (opcional) i l'avatar.
 * Cal sessió iniciada; l'usuari surt SEMPRE de la sessió, mai del formulari. Només POST + CSRF per desar.
 */
class ProfileController extends Controller
{
    private const DB_ERROR = 'No s\'ha pogut desar el perfil per un error del servidor. Torna-ho a provar.';

    /** Mostra el formulari amb les dades actuals. */
    public function edit(): void
    {
        $this->requireLogin();
        $user = User::findById((int) currentUserId());
        $this->showForm($user, ['username' => $user['username']]);
    }

    /** Desa els canvis del perfil. */
    public function update(): void
    {
        $this->requireLogin();
        $userId = (int) currentUserId();
        $user = User::findById($userId);

        // si la peticio supera post_max_size PHP buida $_POST: ho expliquem abans que doni un 403 confus
        if (postExceededLimit()) {
            $this->showForm($user, ['username' => $user['username']], ['avatar' => 'La mida total de l\'enviament supera el límit del servidor. Prova amb un avatar més petit (màxim 2 MB).'], null, 413);
            return;
        }
        $this->requireValidCsrf();

        $username = trim((string) ($_POST['username'] ?? ''));
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $file = $_FILES['avatar'] ?? null;
        $errors = [];

        // 1) nom d'usuari: mateixa validacio i unicitat que al registre (ignorant el propi usuari)
        if ($err = validateUsername($username)) {
            $errors['username'] = $err;
        } elseif (User::usernameExists($username, $userId)) {
            $errors['username'] = 'Aquest nom d\'usuari ja està en ús. Tria\'n un altre.';
        }

        // 2) contrasenya: nomes es canvia si s'omple la nova; llavors cal la contrasenya actual
        $changePassword = $newPassword !== '' || $confirm !== '';
        if ($changePassword) {
            $hash = User::passwordHashById($userId);
            if ($currentPassword === '') {
                $errors['current_password'] = 'Escriu la contrasenya actual per poder canviar-la.';
            } elseif ($hash === null || !password_verify($currentPassword, $hash)) {
                $errors['current_password'] = 'La contrasenya actual no és correcta.';
            }
            if ($err = validatePasswordStrength($newPassword)) {
                $errors['password'] = $err;
            }
            if ($confirm === '') {
                $errors['password_confirm'] = 'Repeteix la contrasenya nova.';
            } elseif ($newPassword !== $confirm) {
                $errors['password_confirm'] = 'Les dues contrasenyes no coincideixen.';
            }
        }

        // 3) avatar: es valida abans de desar res
        [$avatarError] = validateAvatar($file);
        if ($avatarError !== null) {
            $errors['avatar'] = $avatarError;
        }

        if ($errors) {
            $this->showForm($user, ['username' => $username], $errors, null, 422);
            return;
        }

        // 4) es desa: l'avatar nou es puja despres de validar-ho tot, i el vell s'esborra nomes si la BD s'ha actualitzat
        $newAvatar = $user['avatar'];
        $storedPath = null;
        $oldAvatar = null;
        if (hasUploadedFile($file)) {
            [$storedPath, $storeError] = storeAvatar($file);
            if ($storeError !== null) {
                $this->showForm($user, ['username' => $username], ['avatar' => $storeError], null, 422);
                return;
            }
            $newAvatar = $storedPath;
            $oldAvatar = $user['avatar'];
        } elseif (!empty($_POST['remove_avatar'])) {
            $newAvatar = null;
            $oldAvatar = $user['avatar'];
        }

        try {
            $newHash = $changePassword ? password_hash($newPassword, PASSWORD_DEFAULT) : null;
            $saved = User::updateProfile($userId, $username, $newAvatar, $newHash);
        } catch (PDOException $e) {
            deleteAvatar($storedPath);   // no deixem l'avatar nou orfe
            error_log('Desar perfil: ' . $e->getMessage());
            $this->showForm($user, ['username' => $username], [], self::DB_ERROR, 500);
            return;
        }
        if (!$saved) {
            // un altre usuari ha agafat el nom just ara (restriccio UNIQUE)
            deleteAvatar($storedPath);
            $this->showForm($user, ['username' => $username], ['username' => 'Aquest nom d\'usuari ja està en ús. Tria\'n un altre.'], null, 422);
            return;
        }

        deleteAvatar($oldAvatar);
        $_SESSION['username'] = $username;
        $_SESSION['avatar'] = $newAvatar;

        $message = 'Perfil actualitzat correctament.';
        if ($changePassword) {
            // es tanquen els "recorda'm" de tots els dispositius; aquest navegador en rep un de nou si en tenia
            $hadRemember = isset($_COOKIE[REMEMBER_COOKIE]);
            RememberToken::deleteByUser($userId);
            if ($hadRemember) {
                rememberUser($userId);
            }
            $message = 'Perfil i contrasenya actualitzats. S\'han tancat les sessions recordades en altres dispositius.';
        }
        flash('success', $message);
        $this->redirect('/profile');
    }

    /** Renderitza el formulari. $user és la fila actual de la BD (de la qual surt l'avatar mostrat). */
    private function showForm(array $user, array $values, array $errors = [], ?string $formError = null, int $status = 200): void
    {
        $this->view('profile/edit', [
            'title'       => 'El meu perfil',
            'values'      => $values,
            'errors'      => $errors,
            'formError'   => $formError,
            'avatarPath'  => $user['avatar'],
            'profileName' => $user['username'],
        ], $status);
    }
}
