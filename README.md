# osu! Scores

Web en de **puntuacions d'osu!**. Qualsevol visitant veu les scores publicades; els usuaris registrats inicien sessió i **editen només les seves pròpies scores**. Un **administrador** pot gestionar tots els usuaris i totes les scores.

## Funcionalitat

- Llistat públic amb **ordre** (data, títol, PP, score, precisió), **direcció ascendent/descendent**, **filtre per rang** (SS–D), **cerca** i **paginació**.
- **Registre** (nom únic i confirmació de contrasenya, `password_hash`), **login** (`password_verify`, ID de sessió regenerat) i **logout**.
- **Sessió** de 45 minuts d'inactivitat; cookie `HttpOnly` + `SameSite=Lax` (+ `Secure` amb HTTPS).
- **CRUD de les teves scores**: veure ("Les meves scores"), **crear**, **editar** (tots els camps menys `id`, `user_id` i `created_at`) i **eliminar** (amb pàgina de confirmació). Només POST + CSRF; la propietat es comprova al servidor a cada operació.
- CSRF a tots els formularis, escapat de sortida, consultes preparades, validació al servidor.
- **Llistat** amb ordre, filtre per rang i paginació: 2, 4, 6 o 10 scores per pàgina, amb Primera/Anterior/actual/Següent/Última.
- **Tema clar i fosc**: conmutador accessible a la capçalera, preferència desada a `localStorage`, respecta `prefers-color-scheme`.
- **Part 2:** ordenació amb direcció, "Recorda'm", reCAPTCHA, edició del perfil amb avatar, usuari administrador, cerca en directe amb historial i configuracions de seguretat (explicats més avall).

## Instal·lació i execució (XAMPP, Windows)

### Requisits

- **PHP 8.2** amb l'extensió **cURL** activada (la fa servir la verificació del reCAPTCHA; a XAMPP ja ve activada).
- **Apache** amb `mod_rewrite` i **`mod_headers`** (capçaleres de seguretat) i `AllowOverride All` per a `htdocs` (valor per defecte de XAMPP). A `httpd.conf` han de ser actives les línies `LoadModule rewrite_module` i `LoadModule headers_module`.
- **MySQL/MariaDB** (XAMPP) i connexió a Internet si es vol que el reCAPTCHA es mostri (carrega scripts de Google).

### Passos

1. Copia la carpeta del projecte dins `C:\xampp\htdocs\` (qualsevol nom; més avall, `SERVIDOR_PrjF1`).
2. Al Panell de control de XAMPP, engega **Apache** i **MySQL**.
3. Importa la base de dades a phpMyAdmin: pestanya **Importar** i tria `database/pt05_pol_corsin.sql`. **Atenció:** el fitxer comença amb `DROP DATABASE IF EXISTS pt05_pol_corsin`, per tant esborra i recrea la base de dades. Si ja tens dades reals, no el tornis a importar: usa els scripts de `database/migrations/`.
4. **Crea la configuració:** copia `config/config.example.php` com a `config/config.php` (aquest fitxer no es puja a Git). La plantilla ja té la configuració per defecte de XAMPP (`root`, sense contrasenya) i la base de dades `pt05_pol_corsin`; si la teva és diferent, edita `config/config.php`.
5. **Claus del reCAPTCHA:** la plantilla porta les **claus de prova oficials de Google**, que funcionen a qualsevol domini i donen sempre el captcha per vàlid (el widget mostra un avís de prova). Per a un ús real cal registrar un lloc a <https://www.google.com/recaptcha/admin> (tipus **reCAPTCHA v2 "No sóc un robot"**) i posar la clau del lloc i la clau secreta a `recaptcha` → `site_key` i `secret_key` de `config/config.php`.
6. **Carpetes d'imatges:** `public/uploads/scores/` (fons de les targetes) i `public/uploads/avatars/` (avatars) han de ser escriptibles per Apache (a XAMPP ja ho són; en Linux, `chmod 775` i propietari de l'usuari d'Apache). Cada carpeta té el seu `.htaccess` que impedeix executar PHP i només serveix imatges.
7. Obre `http://localhost/SERVIDOR_PrjF1/` (o la ruta de la teva carpeta dins `htdocs`).

## Comptes

### Administrador

| Usuari | Contrasenya |
|---|---|
| `admin` | `Admin!2026Osu` |

Al SQL només hi ha el hash de la contrasenya. **Els administradors només es creen directament a la base de dades** (columna `users.role = 'admin'`): no hi ha cap formulari públic ni cap pantalla que doni o tregui el rol, així que ningú pot fer-se administrador des de la web. Aquesta contrasenya és només per a la correcció i les proves locals; en un ús real cal canviar-la des de "Perfil".

### Comptes de demostració (només per a proves locals)

Comptes **fictícies**: `demo_aiko`, `demo_ren`, `demo_mika` i `demo_kaito`, totes amb la contrasenya **`Osu!Demo2026`** (al SQL només hi ha el hash). Cada compte té 3 scores. **Aquesta contrasenya no s'ha d'usar mai per a usuaris reals.**

## Part 2: què s'ha fet i per què

### Base de dades i connexió

La connexió a la base de dades està **centralitzada a `Database::connection()`**: és l'únic lloc on es crea el `PDO`, i rep el nom de la base de dades (`pt05_pol_corsin`), l'usuari i la contrasenya de `config/config.php`. Cap controlador ni model no escriu el nom de la BD, de manera que canviar-lo només obliga a tocar la configuració. El fitxer `database/pt05_pol_corsin.sql` comença amb `DROP DATABASE IF EXISTS`, `CREATE DATABASE` i `USE`, així es pot importar des de zero. Els canvis d'estructura es lliuren també com a migració additiva a `database/migrations/` (la `003` recull tots els de la part 2).

### Esquema de la base de dades

```mermaid
erDiagram
    users ||--o{ scores : "publica (SET NULL)"
    users ||--o{ remember_tokens : "te (CASCADE)"
    users ||--o{ searches : "fa (CASCADE)"

    users {
        int id PK
        varchar username UK "3-20 caracters, unic"
        varchar password_hash "password_hash()"
        enum role "user | admin"
        varchar avatar "ruta relativa o NULL"
        timestamp created_at
    }
    scores {
        int id PK
        int user_id FK "NULL si l usuari s ha eliminat"
        varchar beatmap_title
        varchar artist
        varchar difficulty_name
        varchar mapper
        decimal star_rating
        smallint bpm
        decimal cs
        decimal ar
        bigint score
        decimal accuracy
        decimal pp
        int max_combo
        int count_300
        int count_100
        int count_50
        int count_miss
        enum rank_result "SS S A B C D"
        varchar image_path "imatge de fons o NULL"
        varchar official_url "URL oficial o NULL"
        tinyint is_published
        timestamp created_at
        timestamp updated_at
    }
    remember_tokens {
        int id PK
        int user_id FK
        char token_hash UK "sha256 del token"
        datetime expires_at "30 dies"
        timestamp created_at
    }
    searches {
        int id PK
        int user_id FK "NULL si no hi havia sessio"
        varchar query_text "maxim 100 caracters"
        timestamp created_at
    }
```

Per obtenir una imatge de l'esquema des de phpMyAdmin: base de dades `pt05_pol_corsin` → pestanya **Més** → **Dissenyador** (i, des d'allà, "Exporta esquema" a PNG o PDF).

### Ordenació del llistat

- Es pot ordenar per **data, títol, PP, score i precisió**, en direcció **ascendent o descendent**. Cada criteri té una direcció per defecte (títol ascendent; la resta, descendent) que es pot invertir.
- **Decisió:** el criteri i la direcció surten d'una **llista blanca** (`Score::SORTS` i `Score::DIRS`) i el model construeix l'`ORDER BY` a partir d'aquests valors, mai amb text de la URL. Un valor no permès es torna al valor per defecte. Això evita la injecció SQL en una part (`ORDER BY`) que no admet paràmetres preparats.
- L'ordre i la direcció es **mantenen en canviar de pàgina**, de filtre o de cerca (tots els enllaços els conserven). Per fer l'ordre estable hi ha un segon criteri per `id`.

### Recorda'm (sessió persistent)

- Al login hi ha la casella "Recorda'm". **No es guarda mai la contrasenya**: es genera un **token aleatori** (`random_bytes`) que només viu a la cookie `osu_remember`; a la base de dades (taula `remember_tokens`) només va el **hash sha256** del token, amb data de caducitat.
- El token **caduca als 30 dies** i es **renova a cada ús** (es descarta l'antic i se'n crea un de nou), de manera que un token robat i ja utilitzat deixa de servir.
- La cookie és `HttpOnly`, `SameSite=Lax` i `Secure` quan s'usa HTTPS. Si el token no existeix, ha caducat o no és vàlid, la cookie s'esborra en silenci. Al **logout** s'esborren el token i la cookie, i en **canviar la contrasenya** s'esborren tots els tokens de l'usuari. En eliminar un usuari, els seus tokens cauen amb `ON DELETE CASCADE`.
- **Decisió:** guardar només el hash fa que, encara que algú llegeixi la taula, no pugui fabricar la cookie. L'inici de sessió automàtic passa per la mateixa funció `loginUser()` que el login normal (regenera l'ID de sessió).

### reCAPTCHA

- Després de **3 intents de login fallits** es mostra un **reCAPTCHA v2** al formulari. La verificació es fa al servidor (cURL a `siteverify` de Google) **abans** de mirar l'usuari i la contrasenya; si no hi ha resposta del captcha, si és invàlid o si falla la xarxa, el resultat és "no vàlid" i es mostra un error genèric.
- El comptador d'intents fallits es guarda a la sessió (`$_SESSION['login_failures']`) i es posa a zero amb un login correcte.
- Les claus van a `config/config.php` (la plantilla porta les claus de prova de Google; vegeu la instal·lació).

### Editar el perfil

- Pàgina `/profile` (només amb sessió): canviar el **nom d'usuari** (mateixes regles que al registre, únic), la **contrasenya** (opcional; exigeix la contrasenya actual i la confirmació, amb les mateixes regles de força) i l'**avatar**.
- **Avatar:** s'accepta JPG, PNG, GIF o WebP, fins a 2 MB; es comprova l'extensió **i el tipus real** del fitxer (`finfo` i `getimagesize`), es desa amb un **nom aleatori** a `public/uploads/avatars/` i només es guarda la ruta relativa a la BD. En canviar-lo o treure'l, es **esborra el fitxer antic**. Si no hi ha avatar, es mostra una inicial dibuixada amb CSS (cap fitxer extern).
- Tots els formularis porten CSRF i el compte que es modifica sempre és el de la sessió, mai un identificador del formulari.

### Usuari administrador

- Columna `users.role` (`user`/`admin`). El rol es guarda a la sessió i es **refresca a cada petició** (`validateSessionUser()`), de manera que treure el rol a la base de dades té efecte de seguida.
- Pàgina **Admin** (`/admin/users`, només administradors): llista d'usuaris amb avatar, rol, data d'alta i nombre de scores; permet **eliminar usuaris** amb una pàgina de confirmació (POST + CSRF). No es poden eliminar ni el propi compte ni altres administradors, i ho comprova el servidor (a més de la SQL, amb `role <> 'admin'`); amagar els botons no és la protecció.
- L'administrador pot **editar i eliminar qualsevol score**, també les que no tenen propietari. Per als usuaris normals segueix la regla de sempre: només les seves.

### Eliminació d'usuaris: què passa amb les seves scores

Quan s'elimina un usuari **les seves scores no s'esborren**: queden **sense propietari** (`scores.user_id = NULL`, clau forana amb `ON DELETE SET NULL`) i es mostren com a **"usuari eliminat"**. Només se n'esborra l'avatar del disc i els seus tokens de "Recorda'm" i historial de cerques (`ON DELETE CASCADE`). Les consultes fan servir `LEFT JOIN` perquè les scores sense propietari continuïn apareixent.

- **Per què:** les scores són **registres de la comunitat** (rànquing, llistats, portada). Que algú esborri el seu compte no hauria de fer desaparèixer dades que altres usuaris veuen i comparen; és el mateix criteri que fan servir els fòrums, que mantenen els missatges d'un usuari eliminat com a anònims.
- **Qui les gestiona:** només un administrador (cap usuari normal pot editar-les ni esborrar-les, perquè ja no són seves).
- **Contrapartida:** poden quedar dades sense propietari que ningú no reclama. L'administrador les pot esborrar a mà quan vulgui.
- **Alternativa descartada: esborrat en cascada** (`ON DELETE CASCADE` a `scores`). És més net (no queden dades òrfenes) i era el comportament de la part 1, però fa desaparèixer del rànquing i dels llistats scores que la resta d'usuaris veu, i és irreversible si es fa un clic equivocat.

### Cerca amb historial

- Barra de cerca al llistat: cerca per **títol, artista i mapper** amb `LIKE` amb **paràmetres preparats**; els caràcters `%` i `_` (i el d'escapament) es **busquen com a text**, no com a comodins. Es combina amb l'ordre, la direcció, el filtre de rang i la paginació.
- **Sense JavaScript** funciona: és un formulari GET que s'envia amb Enter. **Amb JavaScript**, la cerca és **en directe**: 300 ms després de l'última tecla es demana a `/scores/search` un fragment d'HTML (el mateix parcial que usa la pàgina completa), es cancel·la la petició anterior amb `AbortController`, s'actualitza el llistat sense recarregar, es manté la URL amb `history.replaceState` i es mostra l'estat "Buscant…" o el missatge "Cap resultat". El resum del resultat s'anuncia a una regió `role="status"`.
- **Historial:** les cerques es desen a la taula `searches` (text de com a màxim 100 caràcters, `user_id` si hi ha sessió, data) només quan s'envia amb Enter o quan l'usuari deixa d'escriure uns segons (POST + CSRF). No es desen les buides ni dues iguals seguides. Els usuaris amb sessió veuen les **últimes 5 cerques** diferents com a enllaços.
- **Decisió per als visitants sense sessió:** la cerca es desa igualment (amb `user_id` NULL) però **no veuen historial**: sense compte no hi ha manera fiable de saber quines cerques són seves, i és la solució més simple.

## Configuracions de seguretat

Tot el que s'ha aplicat (parts 1 i 2), amb l'amenaça que cobreix:

| Mesura | Amenaça que cobreix |
|---|---|
| `password_hash` i `password_verify`; error genèric i hash fals per igualar temps | Robatori de contrasenyes si es filtra la BD; enumeració d'usuaris |
| ID de sessió regenerat al login; caducitat per inactivitat de 45 min; cookies `HttpOnly`, `SameSite=Lax` i `Secure` amb HTTPS | Fixació i robatori de sessió |
| **CSRF** a tots els formularis i peticions POST (login, registre, logout, scores, perfil, esborrar usuari, historial); cap acció que modifiqui dades per GET; el logout és POST | Peticions falsificades des d'una altra web |
| Consultes **preparades** (PDO) a tots els models; llistes blanques per a ordre, direcció, rang i mida de pàgina | Injecció SQL |
| Tota la sortida escapada amb `e()`; el text cercat també | XSS |
| Propietat comprovada al servidor i repetida a la SQL (`AND user_id`); rol d'administrador comprovat al servidor, no només amagant botons | Tocar scores d'altri; escalada de privilegis |
| Pujades (fons i avatars): tipus real amb `finfo` i `getimagesize`, mida i dimensions màximes, nom aleatori, ruta revalidada abans de mostrar o esborrar | Fitxers maliciosos, *path traversal* |
| URL oficial amb patró estricte (`https://osu.ppy.sh/scores/...`), `rel="noopener noreferrer"` | Enllaços perillosos i XSS |
| "Recorda'm": token aleatori, només el hash sha256 a la BD, caducitat 30 dies, renovació a cada ús, esborrat al logout i en canviar la contrasenya | Robatori de la taula de tokens; reutilització d'un token |
| **reCAPTCHA** v2 després de 3 intents fallits (verificat al servidor) | Força bruta automatitzada |
| Canvi de contrasenya exigeix la contrasenya actual | Segrest del compte amb una sessió oberta |
| `.htaccess` de l'arrel: **sense llistat de directoris**; bloqueig d'accés directe a `app/`, `config/`, `database/`, `storage/`, `tools/`, `.git`, fitxers ocults, `.sql`, `.log`, `.env`, `.md`, còpies, `composer*` i `config*.php` | Descàrrega de configuració, volcats de la BD o codi font |
| A `public/` només s'executa `index.php`; a `public/uploads/` (i `avatars/`) no s'executa PHP i només se serveixen imatges | Executar un PHP pujat |
| Capçaleres amb `mod_headers`: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` i **Content-Security-Policy** (només el propi domini i el reCAPTCHA; sense scripts en línia); sense `X-Powered-By` | *Clickjacking*, endevinar tipus de fitxer, XSS, fuga d'informació |
| `display_errors` apagat (a `index.php` i al `.htaccess`); els errors van a `storage/logs/error.log`; la pàgina 500 és genèrica | Fuga de rutes i estructura interna |
| Cap redirecció usa un paràmetre de la URL o del formulari | *Open redirect* |
| Límit de 100 scores per usuari | Abús d'espai |

### Limitacions conegudes

- **El comptador del reCAPTCHA és a la sessió:** si l'atacant esborra les cookies, el comptador es reinicia. No hi ha límit d'intents per IP ni per compte.
- **El reCAPTCHA necessita JavaScript i els servidors de Google:** sense JavaScript o sense Internet no es pot completar. Les claus de la plantilla són de prova (accepten qualsevol resposta); en producció cal registrar-ne de pròpies.
- **Les sessions normals no es tanquen en canviar la contrasenya:** es tanquen els "Recorda'm" (tokens), però les altres sessions ja obertes duren fins a 45 minuts d'inactivitat.
- **`s=1` per GET a l'historial de cerques:** per poder desar la cerca amb Enter sense JavaScript, un enllaç amb `s=1` modifica dades per GET (afegeix un text a l'historial de qui el visita). L'impacte és només un text en una llista; tota la resta de modificacions són POST amb CSRF.
- **El `.htaccess` només protegeix amb Apache** (i `AllowOverride All`). En producció és millor que `app/`, `config/` i similars quedin fora de l'arrel pública.
- **La CSP manté `style-src 'unsafe-inline'`** perquè les targetes fan servir atributs `style=""` (imatge de fons i color de dificultat) i el widget del reCAPTCHA també en posa.
- **No hi ha HSTS** i la cookie `Secure` no s'ha provat mai amb HTTPS. Les imatges pujades **no es tornen a codificar** (GD no està activat a XAMPP), per tant conserven les metadades EXIF.
- No hi ha recuperació de contrasenya ni eliminació del propi compte (no es demanava).

## Estructura

```
app/Core, Controllers, Models, Views, Helpers   MVC
config/   database/   public/   storage/   tools/
```

- `app/Helpers/`: funcions soltes agrupades per tema (`auth`, `csrf`, `remember`, `recaptcha`, `avatar`, `search`, `upload`, `ownership`...).
- `database/`: SQL principal i `migrations/`.
- `tools/`: proves automàtiques (`tests.php`, `browser-check.mjs`).

## Proves

Amb Apache i MySQL engegats:

```
C:\xampp\php\php.exe tools\tests.php       (proves d'integració: rutes, sessió, CSRF, propietat, pujades, cerca, seguretat...)
node tools\browser-check.mjs               (comprovacions amb Chrome real; cal Node 22 i Chrome)
```

Les proves fan servir la base de dades real i només creen i esborren usuaris `test_*` i les seves dades.

## Decisions tècniques

- MVC propi i mínim: front controller, router, models amb PDO, vistes amb parcials reutilitzables.
- Seguretat per defecte: `password_hash`, consultes preparades, CSRF, escapat, propietat comprovada al servidor (controlador **i** `WHERE user_id` a l'`UPDATE`).
- Sense frameworks ni llibreries externes; la lògica solta són funcions a `app/Helpers`.
- BD `pt05_pol_corsin` coherent a tot arreu (SQL, `config.example.php` i aquest README).
