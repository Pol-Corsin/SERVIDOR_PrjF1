# osu! Scores

Web en de **puntuacions d'osu!**. Qualsevol visitant veu les scores publicades; els usuaris registrats inicien sessió i **editen només les seves pròpies scores**.

## Funcionalitat

- Llistat públic amb **ordre** (recents, PP, score, precisió), **filtre per rang** (SS–D) i **paginació**.
- **Registre** (nom únic i confirmació de contrasenya, `password_hash`), **login** (`password_verify`, ID de sessió regenerat) i **logout**.
- **Sessió** de 45 minuts d'inactivitat; cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` amb HTTPS).
- **CRUD de les teves scores**: veure ("Les meves scores"), **crear**, **editar** (tots els camps menys `id`, `user_id` i `created_at`) i **eliminar** (amb pàgina de confirmació). Només POST + CSRF; la propietat es comprova al servidor a cada operació.
- CSRF a tots els formularis, escapat de sortida, consultes preparades, validació al servidor.
- **Llistat** amb ordre, filtre per rang i paginació: 2, 4, 6 o 10 scores per pàgina, amb Primera/Anterior/actual/Següent/Última.
- **Tema clar i fosc**: conmutador accessible a la capçalera, preferència desada a `localStorage`, respecta `prefers-color-scheme`.

## Instal·lació i execució (XAMPP, Windows)

1. Copia la carpeta del projecte dins `C:\xampp\htdocs\` (qualsevol nom; més avall, `SERVIDOR_PrjF1`).
2. Al Panell de control de XAMPP, engega **Apache** i **MySQL**.
3. Importa la base de dades a phpMyAdmin:
4. La carpeta `public/uploads/scores/` ha de ser escriptible per Apache (a XAMPP ja ho és). Hi es guarden les imatges de fons.
5. **Crea la configuració:** copia `config/config.example.php` com a `config/config.php` (aquest fitxer no es puja a Git). La plantilla ja té la configuració per defecte de XAMPP (`root`, sense contrasenya); si la teva és diferent, edita `config/config.php`.
6. Obre `http://localhost/SERVIDOR_PrjF1/` (o la ruta de la teva carpeta dins `htdocs`).

## Comptes de demostració (només per a proves locals)

Comptes **fictícies**: `demo_aiko`, `demo_ren`, `demo_mika` i `demo_kaito`, totes amb la contrasenya **`Osu!Demo2026`** (al SQL només hi ha el hash). Cada compte té 3 scores. **Aquesta contrasenya no s'ha d'usar mai per a usuaris reals.**

## Estructura

```
app/Core, Controllers, Models, Views, Helpers   MVC
config/   database/   public/   storage/   tools/
```

## Decisions tècniques

- MVC propi i mínim: front controller, router, models amb PDO, vistes amb parcials reutilitzables.
- Seguretat per defecte: `password_hash`, consultes preparades, CSRF, escapat, propietat comprovada al servidor (controlador **i** `WHERE user_id` a l'`UPDATE`).
- BD `pt04_pol_corsin` coherent a tot arreu.
