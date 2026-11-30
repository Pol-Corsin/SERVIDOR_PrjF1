# osu! Scores

> Autor: **Pol Corsin** · Pràctica PT04 · Desenvolupament web en entorn servidor

Web en català de **puntuacions d'osu!**. Qualsevol visitant veu les scores publicades; els usuaris registrats inicien sessió i **editen només les seves pròpies scores**. Dades de demostració fictícies; aquest web no té cap relació amb osu!.

**Estat:** complet i ampliat. Tests automàtics: **294** d'integració + **176** en un Chrome real, tots correctes. Queden proves manuals pendents (lector de pantalla, fotos reals, zoom, HTTPS) i uns quants punts oberts (vegeu [Limitacions](#limitacions)).

## Funcionalitat

- Llistat públic amb **ordre** (recents, PP, score, precisió), **filtre per rang** (SS–D) i **paginació**; detall de cada score.
- **Registre** (nom únic, força i confirmació de contrasenya, `password_hash`), **login** (`password_verify`, ID de sessió regenerat) i **logout**.
- **Sessió** de 45 minuts d'inactivitat; cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` amb HTTPS).
- **CRUD de les teves scores**: veure ("Les meves scores"), **crear**, **editar** (tots els camps menys `id`, `user_id` i `created_at`) i **eliminar** (amb pàgina de confirmació). Només POST + CSRF; la propietat es comprova al servidor a cada operació.
- CSRF a tots els formularis, escapat de sortida, consultes preparades, validació al servidor.
- **Targeta compacta**: una sola superfície amb files separades per línies fines (sense caixes interiors), que s'adapta al contingut a escriptori, tauleta i mòbil.
- **Dificultat amb color**: el número i el contorn de les estrelles segueixen una escala de 0 (gris fosc) a 10 (negre) amb decimals interpolats, llegible als dos temes; amb previsualització en directe al formulari.
- **Imatge de fons** opcional a cada targeta (JPEG, PNG o WebP de fins a 5 MB), amb vista prèvia, substitució, eliminació i esborrat segur; i **URL oficial** opcional que mostra el botó "Official score".
- **Llistat** amb ordre, filtre per rang i paginació: 2, 4, 6 o 10 scores per pàgina, amb Primera/Anterior/actual/Següent/Última.
- **Fons animat** suau (sense rejilla), que s'atura amb `prefers-reduced-motion`.
- **Tema clar i fosc**: conmutador accessible a la capçalera, preferència desada a `localStorage`, respecta `prefers-color-scheme` i no parpelleja en carregar.
- Disseny responsive, centrat i accessible (WCAG 2.2 AA) inspirat en una targeta de puntuació d'osu!.

## Instal·lació i execució (XAMPP, Windows)

No calen comandes especials.

1. Copia la carpeta del projecte dins `C:\xampp\htdocs\` (qualsevol nom; més avall, `SERVIDOR_PrjF1`).
2. Al Panell de control de XAMPP, engega **Apache** i **MySQL**.
3. Importa la base de dades a phpMyAdmin:
   - **Instal·lació nova:** `http://localhost/phpmyadmin` → **Importa** → `database/pt04_pol_corsin.sql`. Crea la BD, les taules i les dades; no cal crear res abans.
   - **Ja tens la BD d'una versió anterior i vols conservar les dades:** a phpMyAdmin selecciona `pt04_pol_corsin` → **Importa** i executa, **en aquest ordre i només les que et falten**, `database/migrations/001_scores_extra_fields.sql` i `database/migrations/002_score_image_and_official_url.sql`. Només afegeixen columnes opcionals; no toquen cap dada.
4. La carpeta `public/uploads/scores/` ha de ser escriptible per Apache (a XAMPP ja ho és). Hi es guarden les imatges de fons.
5. **Crea la configuració:** copia `config/config.example.php` com a `config/config.php` (aquest fitxer no es puja a Git). La plantilla ja té la configuració per defecte de XAMPP (`root`, sense contrasenya); si la teva és diferent, edita `config/config.php`.
6. Obre `http://localhost/SERVIDOR_PrjF1/` (o la ruta de la teva carpeta dins `htdocs`).

`mod_rewrite` ve activat per defecte a XAMPP; si les rutes donen 404, comprova a `C:\xampp\apache\conf\httpd.conf` que la línia `LoadModule rewrite_module` no estigui comentada i que el directori `htdocs` tingui `AllowOverride All`.

## Abans de reimportar la base de dades

Fes una còpia: `C:\xampp\mysql\bin\mysqldump.exe -u root pt04_pol_corsin > copia.sql`. **No reimportis `pt04_pol_corsin.sql` si hi ha comptes reals**: recrea la taula `users`.

## Si veus un error en crear una score

Si has tornat a importar `pt04_pol_corsin.sql` mentre tenies la sessió oberta, el teu compte pot haver desaparegut (el fitxer recrea la taula `users`). L'aplicació ho detecta i et porta a `/login` amb un missatge; torna a registrar-te. Els detalls tècnics de l'error són a `storage/logs/error.log`. Per afegir camps nous sense perdre dades, usa les migracions (`database/migrations/`), no el fitxer principal.

## Comptes de demostració (només per a proves locals)

Comptes **fictícies**: `demo_aiko`, `demo_ren`, `demo_mika` i `demo_kaito`, totes amb la contrasenya **`Osu!Demo2026`** (al SQL només hi ha el hash). Cada compte té 3 scores. **Aquesta contrasenya no s'ha d'usar mai per a usuaris reals.**

## Com provar-ho

**Registre:** `/register` → prova una contrasenya curta (error), contrasenyes diferents (error) i el nom `demo_aiko` (ja existeix). Amb dades vàlides et porta a `/login`.

**Login:** entra amb `demo_aiko` / `Osu!Demo2026` → vas a "Les meves scores". Amb una contrasenya incorrecta veuràs un error genèric.

**Crear:** a "Les meves scores" prem **Afegeix una score**. Prova una precisió de 150 (error amb els valors conservats) i després una de vàlida: la score és teva i surt al llistat públic.

**Editar:** prem **Edita** en una score teva i canvia valors.

**Eliminar:** prem **Elimina**: primer veuràs una pàgina de confirmació; no s'esborra res fins que prems "Sí, elimina la score".

**Seguretat:** mentre estàs com `demo_aiko`, obre `/scores/4/edit` o `/scores/4/delete` (són de `demo_ren`): has de veure un **403**. Les scores dels altres no mostren botons d'edició ni d'eliminació.

**Imatge i URL oficial:** en crear o editar una score, tria una imatge (JPEG/PNG/WebP, màx. 5 MB): veuràs una vista prèvia. Escriu una URL com `https://osu.ppy.sh/scores/123456789` per veure el botó "Official score" a la targeta. Prova a pujar un fitxer de text amb extensió `.png` o una URL d'un altre domini: han de ser rebutjats.

**Dificultat:** en editar les estrelles (0–10) veuràs com canvia el color de la pastilla en directe; a `/guia-estils` hi ha tota l'escala.

**Paginació:** a "Totes les scores" tria 2, 4, 6 o 10 per pàgina, canvia l'ordre o el rang i navega amb Primera/Anterior/Següent/Última: els filtres es conserven.

**Tema:** el botó "Mode fosc" de la capçalera alterna entre tema fosc i clar; es recorda a la propera visita. Si no has triat res, segueix el tema del sistema.

**Sessió:** inactivitat de 45 min = caducitat (comprovat per test; a mà, pots baixar `inactivity_time` a `config/config.php`, per exemple a 60 segons, i recuperar-lo després).

## Tests automàtics

Amb Apache i MySQL engegats:

```
C:\xampp\php\php.exe tools\tests.php       (294: rutes, registre, login, cookies, CSRF, CRUD i propietat, imatges, URL oficial, paginació, caducitat, XSS, temes, estructura d'accessibilitat)
C:\xampp\php\php.exe tools\contrast.php    (47 parells per tema + fons animat + escala de dificultat, WCAG 2.2 AA)
node tools\browser-check.mjs               (176 al Chrome real: contrast renderitzat en el pitjor cas, 320 px, temes, focus, imatges, paginació, fons animat, flux complet; cal Node 22 i Chrome)
```

Els tests creen usuaris `test_xxxx` (i imatges temporals) i ho esborren tot en acabar; no toquen les scores de demostració.
## Estructura

```
app/Core, Controllers, Models, Views, Helpers   MVC
config/   database/   public/   storage/   tools/
```

## Decisions tècniques destacades

- MVC propi i mínim: front controller, router, models amb PDO, vistes amb parcials reutilitzables.
- Seguretat per defecte: `password_hash`, consultes preparades, CSRF, escapat, propietat comprovada al servidor (controlador **i** `WHERE user_id` a l'`UPDATE`).
- BD `pt04_pol_corsin` coherent a tot arreu (l'enunciat menciona `pt03` en un exemple: s'ha considerat una inconsistència).
- Tipografia Nunito autoallotjada (sense CDN); cap dependència externa.

## Limitacions

Sense límit d'intents de login i sense recuperació de contrasenya; les imatges pujades **no es recodifiquen** (GD no està activat al PHP d'aquest XAMPP: es conserven les metadades EXIF); `Secure` de la cookie no provat amb HTTPS real; l'error de la BD en crear/editar/eliminar està revisat al codi però no provat automàticament.