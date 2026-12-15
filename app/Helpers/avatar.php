<?php
/**
 * Pujada SEGURA de l'avatar de l'usuari (perfil). Segueix les mateixes idees que upload.php:
 *  - Es valida l'extensió del nom I el tipus REAL pel contingut (finfo + getimagesize).
 *  - Només JPG, PNG, GIF i WebP. Màxim 2 MB i 4000x4000 px.
 *  - El nom del fitxer és aleatori i l'extensió la posa el servidor; el nom original no s'usa mai.
 *  - A la BD només es guarda la ruta relativa, i se'n torna a validar el format abans de mostrar-la o esborrar-la.
 *  - La carpeta public/uploads/avatars/ té un .htaccess que desactiva l'execució de PHP.
 */

const AVATAR_MAX_BYTES = 2 * 1024 * 1024;     // 2 MB
const AVATAR_MAX_SIDE = 4000;                 // píxels per costat
const AVATAR_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
const AVATAR_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

function avatarDir(): string
{
    return ROOT_PATH . '/public/uploads/avatars';
}

/** Ruta relativa vàlida? Només "uploads/avatars/<32 hex>.(jpg|png|gif|webp)". */
function isSafeAvatarPath(mixed $path): bool
{
    return is_string($path) && preg_match('#^uploads/avatars/[a-f0-9]{32}\.(jpg|png|gif|webp)$#', $path) === 1;
}

/** URL pública de l'avatar, o null si no en té o la ruta guardada no és vàlida. */
function avatarUrl(mixed $path): ?string
{
    return isSafeAvatarPath($path) ? asset($path) : null;
}

/**
 * Valida l'avatar pujat SENSE desar-lo. Retorna [error|null, extensió|null].
 * Si no s'ha seleccionat cap fitxer, retorna [null, null].
 */
function validateAvatar(?array $file): array
{
    if (!hasUploadedFile($file)) {
        return [null, null];
    }
    $code = (int) $file['error'];
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        return ['L\'avatar és massa gran. El màxim és de 2 MB.', null];
    }
    if ($code !== UPLOAD_ERR_OK) {
        return [uploadErrorMessage($code), null];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['No s\'ha pogut pujar l\'avatar. Torna-ho a provar.', null];
    }

    // 1) extensió del nom (només com a primera comprovació)
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, AVATAR_EXTENSIONS, true)) {
        return ['L\'avatar ha de ser un fitxer JPG, PNG, GIF o WebP.', null];
    }

    // 2) mida
    $size = (int) @filesize($tmp);
    if ($size <= 0) {
        return ['El fitxer és buit.', null];
    }
    if ($size > AVATAR_MAX_BYTES) {
        return ['L\'avatar és massa gran. El màxim és de 2 MB.', null];
    }

    // 3) tipus REAL pel contingut
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    $info = @getimagesize($tmp);
    $typeOk = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
    if (!isset(AVATAR_TYPES[$mime]) || $info === false || ($typeOk[$info[2]] ?? null) !== $mime) {
        return ['El fitxer no és una imatge vàlida. Només s\'accepten JPG, PNG, GIF i WebP.', null];
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] > AVATAR_MAX_SIDE || $info[1] > AVATAR_MAX_SIDE) {
        return ['L\'avatar és massa gran en píxels (màxim 4000 x 4000).', null];
    }

    // 4) defensa addicional: cap codi PHP ni <script dins del fitxer
    $content = (string) file_get_contents($tmp);
    if (stripos($content, '<?php') !== false || strpos($content, '<?=') !== false || stripos($content, '<script') !== false) {
        return ['El fitxer no és una imatge vàlida. Només s\'accepten JPG, PNG, GIF i WebP.', null];
    }
    return [null, AVATAR_TYPES[$mime]];
}

/** Valida i DESA l'avatar amb un nom aleatori. Retorna [ruta relativa|null, error|null]. */
function storeAvatar(?array $file): array
{
    [$error, $ext] = validateAvatar($file);
    if ($error !== null || $ext === null) {
        return [null, $error];
    }
    $dir = avatarDir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        error_log('No es pot crear la carpeta d\'avatars: ' . $dir);
        return [null, 'No s\'ha pogut desar l\'avatar per un error del servidor.'];
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;      // nom aleatori: l'original no s'usa mai
    $target = $dir . '/' . $name;
    if (!@move_uploaded_file((string) $file['tmp_name'], $target)) {
        error_log('move_uploaded_file ha fallat cap a ' . $target);
        return [null, 'No s\'ha pogut desar l\'avatar per un error del servidor.'];
    }
    @chmod($target, 0644);
    return ['uploads/avatars/' . $name, null];
}

/** Esborra un avatar. Només actua si la ruta té el format vàlid i és dins de la carpeta d'avatars. */
function deleteAvatar(mixed $path): void
{
    if (!isSafeAvatarPath($path)) {
        return;
    }
    $real = realpath(avatarDir() . '/' . basename((string) $path));
    $dir = realpath(avatarDir());
    if ($real !== false && $dir !== false && str_starts_with($real, $dir . DIRECTORY_SEPARATOR) && is_file($real)) {
        if (!@unlink($real)) {
            error_log('No s\'ha pogut esborrar l\'avatar ' . $real);
        }
    }
}
