<?php
/**
 * Comprovació de propietat d'una score. Es consulta SEMPRE a la base de dades del servidor:
 * amagar el botó "Edita" no és seguretat, aquesta comprovació sí.
 */

function userOwnsScore(int $scoreId, int $userId): bool
{
    return Score::isOwnedBy($scoreId, $userId);
}

/**
 * Pot l'usuari de la sessió gestionar (editar/eliminar) aquesta score? El propietari sí, i l'administrador
 * també (tingui la score propietari o no). Una score sense propietari només la pot gestionar un admin.
 */
function canManageScore(int $scoreId, int $userId): bool
{
    return isAdmin() || userOwnsScore($scoreId, $userId);
}

/**
 * Valor de user_id per a les consultes d'editar/eliminar d'una score: l'usuari de la sessió o,
 * si és admin, null (sense la condició `AND user_id`). Només s'ha d'usar DESPRÉS de canManageScore().
 */
function scoreOwnerScope(): ?int
{
    return isAdmin() ? null : currentUserId();
}
