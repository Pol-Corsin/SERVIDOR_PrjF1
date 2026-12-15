<?php
/**
 * Controlador del panell d'administració: llistat d'usuaris i eliminació d'usuaris.
 * Totes les accions exigeixen un administrador (comprovat al servidor amb requireAdmin()).
 * Eliminar és POST + CSRF, amb una pàgina de confirmació. Un admin no pot eliminar-se a si mateix ni a un altre admin.
 * Les scores de l'usuari eliminat no s'esborren: queden sense propietari (user_id NULL).
 */
class AdminController extends Controller
{
    private const DB_ERROR = 'No s\'ha pogut eliminar l\'usuari per un error del servidor. Torna-ho a provar.';

    /** Llistat d'usuaris amb rol, data d'alta i nombre de scores. */
    public function users(): void
    {
        $this->requireAdmin();
        $this->view('admin/users', [
            'title' => 'Administració d\'usuaris',
            'users' => User::listWithScoreCount(),
        ]);
    }

    /** Pàgina de confirmació: no esborra res. */
    public function confirmDelete(int $id): void
    {
        $user = $this->loadDeletableUserOrFail($id);
        $this->view('admin/delete', [
            'title'      => 'Elimina l\'usuari',
            'user'       => $user,
            'scoreCount' => Score::countByUser($id),
        ]);
    }

    /** Elimina l'usuari: només per POST + CSRF + rol d'admin. Només s'esborra del disc el seu avatar. */
    public function destroy(int $id): void
    {
        $user = $this->loadDeletableUserOrFail($id);
        $this->requireValidCsrf();

        try {
            $scoreCount = Score::countByUser($id);
            if (User::delete($id) > 0) {
                deleteAvatar($user['avatar']);   // només DESPRÉS d'esborrar-lo de la BD; les imatges de les scores es queden
                flash('success', 'Usuari «' . $user['username'] . '» eliminat. Les seves ' . $scoreCount . ' scores es queden sense propietari.');
            } else {
                flash('error', 'No s\'ha pogut eliminar l\'usuari.');
            }
        } catch (PDOException $e) {
            error_log('Eliminar usuari ' . $id . ': ' . $e->getMessage());
            flash('error', self::DB_ERROR);
        }
        $this->redirect('/admin/users');
    }

    /**
     * Carrega l'usuari a eliminar i comprova les regles al servidor:
     * - cal ser admin; si l'usuari no existeix, 404;
     * - un admin no pot eliminar-se a si mateix ni a un altre admin (403).
     */
    private function loadDeletableUserOrFail(int $id): array
    {
        $this->requireAdmin();
        $user = User::findById($id);
        if ($user === null) {
            $this->abort(404);
            exit;
        }
        if ($id === currentUserId()) {
            $this->abort(403, 'No pots eliminar el teu propi compte.');
            exit;
        }
        if ($user['role'] === 'admin') {
            $this->abort(403, 'No es pot eliminar un altre administrador.');
            exit;
        }
        return $user;
    }
}
