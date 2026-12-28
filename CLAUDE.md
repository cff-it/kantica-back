# CLAUDE.md — Choralis Back-end

> Chorale Francophone de Faravohitra — Guide d'architecture pour Claude Code

---

## Workflow (vibe-coding)

- **Pas de plan d'implémentation** : implémenter directement la demande, sans rédiger de plan au préalable
  ni attendre de validation.
- **Plan de tests après implémentation** : une fois le code écrit, rédiger un plan de tests dans le dossier
  de la session (`session-tracking/<story>/<sous-ticket>/`), contenant :
  - les scénarios à tester (cas nominaux, cas d'erreur, cas limites) ;
  - pour chaque scénario : prérequis, étapes (requête HTTP, payload), résultat attendu (code HTTP, réponse, état en BDD) ;
  - les tests automatisés écrits ou à écrire (Feature / Unit).
- **Tickets sur Notion** : les tickets sont dans Notion. L'utilisateur donne le numéro du ticket (ex. `KAN-13`) ;
  il faut alors :
  1. retrouver le ticket dans Notion et traiter ses tâches **backend** uniquement ;
  2. **commiter** le travail ;
  3. **cocher** dans le ticket Notion les tâches backend traitées (après le commit, pas avant).

---

## Stack technique

- **Framework** : Laravel
- **Pattern** : Action Pattern (`__invoke()`)
- **API** : Laravel Sanctum
- **Rôles & permissions** : Spatie Laravel-Permission
- **BDD** : PostgreSQL + Eloquent ORM

---

## Architecture des dossiers

```
app/
├── Http/
│   ├── Controllers/        # Reçoit la requête, délègue à une Action — rien d'autre
│   ├── Requests/           # Validation FormRequest uniquement
│   └── Resources/          # Formatage des réponses API (API Resources)
│
├── Actions/                # ⭐ Cœur métier — 1 classe = 1 action
│   ├── Song/
│   │   ├── CreateSong.php
│   │   ├── UpdateSong.php
│   │   └── AttachSongToMass.php
│   ├── Mass/
│   │   ├── CreateMass.php
│   │   └── GeneratePptx.php
│   ├── Event/
│   │   ├── CreateEvent.php
│   │   ├── RegisterMember.php
│   │   └── CheckInMember.php
│   └── User/
│       ├── CreateUser.php
│       └── AssignRole.php
│
├── Models/                 # Eloquent pur — zéro logique métier
├── Repositories/           # Requêtes BDD uniquement
├── DTOs/                   # Objets de transfert typés entre les couches
└── Policies/               # Autorisations Laravel
```

---

## Règles fondamentales

### 1. Le Controller ne fait que déléguer

```php
// ✅ Correct
public function store(CreateSongRequest $request, CreateSong $action): JsonResponse
{
    $song = $action($request->toDTO());
    return SongResource::make($song);
}

// ❌ Interdit — logique métier dans le controller
public function store(Request $request): JsonResponse
{
    $song = Song::create([...]);
    // traitement...
}
```

### 2. Les Actions sont des `readonly class` avec `__invoke()`

```php
// ✅ Correct
readonly class CheckInMember
{
    public function __construct(
        private EventRepository $events,
        private UserRepository $users,
    ) {}

    public function __invoke(CheckInDTO $dto): EventCheck
    {
        // toute la logique ici
    }
}

// ❌ Interdit — ne pas utiliser execute()
class CheckInMember
{
    public function execute(CheckInDTO $dto): EventCheck { ... }
}

// ❌ Interdit — class non readonly
class CheckInMember
{
    public function __construct(
        private EventRepository $events,
    ) {}
}
```

### 3. Une Action = une responsabilité

- Si une classe a besoin de **plusieurs méthodes publiques**, ce n'est plus une Action — c'est un **Service**
- Un Service a des méthodes nommées explicitement (`attach()`, `detach()`, etc.)
- Les Actions restent **atomiques et testables indépendamment**

### 4. Les Models ne contiennent pas de logique métier

```php
// ✅ Autorisé dans un Model
class Song extends Model
{
    protected $fillable = [...];
    protected $casts = [...];

    public function sections(): HasMany { ... }    // relation
    public function themes(): BelongsToMany { ... } // relation
}

// ❌ Interdit dans un Model
public function attachToMass(Mass $mass): void
{
    // logique métier — va dans une Action
}
```

### 5. Les DTOs typent les données entre les couches

```php
class CheckInDTO
{
    public function __construct(
        public readonly int $userId,
        public readonly int $eventId,
        public readonly Carbon $checkedAt,
    ) {}
}

// Dans le FormRequest
public function toDTO(): CheckInDTO
{
    return new CheckInDTO(
        userId: $this->user()->id,
        eventId: $this->input('event_id'),
        checkedAt: now(),
    );
}
```

---

## Ce qui est interdit

| ❌ Interdit | ✅ Remplacer par |
|---|---|
| Logique métier dans les Controllers | Action |
| Logique métier dans les Models | Action |
| `execute()` dans les Actions | `__invoke()` |
| `class` simple pour une Action | `readonly class` |
| Fat Controller (>10 lignes par méthode) | Découper en Actions |
| DDD / CQRS / Clean Architecture complète | Action Pattern suffisant |
| Requêtes BDD dans les Controllers | Repository |

---

## Modules du projet

| Module | Actions principales |
|---|---|
| **Répertoire chants** | `CreateSong`, `UpdateSong`, `AttachSongToMass`, `ListSongsAction` (`GET /api/songs`, KAN-18 : recherche par titre ou auteur, 20 par page ; KAN-95 : `?category=` ; KAN-96 : `?libretto=`, tri par page, un nombre seul trouve la page ; KAN-98 : noms usuels cherchés, `matched_alias` ; KAN-99 : `?mass_setting=` ; KAN-101 : recherche en SQL dans tout le chant, `match` ; KAN-102 : `categories[]`, `with_score`, `with_video` ; KAN-108 : `suggest_category`, `suggest_season`, `suggested`), `RefreshSongSearchAction` (`app:refresh-song-search`, KAN-101), `ListMassSettingsAction`, `ShowMassSettingAction`, `CreateMassSettingAction`, `UpdateMassSettingAction`, `DeleteMassSettingAction` (`/api/mass-settings`, KAN-99 : messes chantées), `StoreSongScoreAction`, `UpdateSongScoreAction`, `DeleteSongScoreAction`, `OpenSongScoreAction` (partitions, KAN-100), `ListSongCategoriesAction`, `CreateSongCategoryAction`, `UpdateSongCategoryAction`, `DeleteSongCategoryAction` (`/api/song-categories`, KAN-95, qui remplacent les thèmes liturgiques de KAN-23), `ListLibrettiAction`, `CreateLibrettoAction`, `UpdateLibrettoAction`, `DeleteLibrettoAction` (`/api/libretti`, KAN-96 : livrets et page d'un chant dans chacun), `ShowSongAction` (`GET /api/songs/{song}`, fiche du cantique, KAN-25 : `display_number`, `can.update`), `DeleteSongAction` (`DELETE /api/songs/{song}`, admin) |
| **Liturgie messes** | `ListMassesAction` (`GET /api/masses?period=upcoming\|past&page=`, KAN-21), `CreateMassAction` (`POST /api/masses`, KAN-21 : parties créées vides dans l'ordre liturgique), `UpdateMassAction` et `DeleteMassAction` (`PUT` et `DELETE /api/masses/{mass}`, KAN-21), `DuplicateMassAction` (`POST /api/masses/{mass}/duplicate`, KAN-24), `ListMassStructureAction` et `UpdateMassStructureAction` (`GET` et `PUT /api/mass-structure`, KAN-107 : structure des messes de la chorale, recopiée par chaque nouvelle messe), `ShowChoirSettingsAction` et `UpdateChoirSettingsAction` (`GET` et `PATCH /api/choir-settings`, KAN-106 : heure habituelle des messes ; création et duplication reçoivent aussi l'heure et « Messe dominicale »), `FetchMassReadingsAction` (`POST /api/masses/{mass}/readings`, KAN-109 : lectures du jour de l'AELF, aussi récupérées à la création et à la duplication) et `ShowLiturgicalDayAction` (`GET /api/liturgical-days/{date}`, KAN-109 : nom du jour proposé), éléments d'une messe : `AddMassPartAction`, `UpdateMassPartAction`, `RemoveMassPartAction`, `SetMassPartOrderAction` (`POST /api/masses/{mass}/parts`, `PUT` et `DELETE …/parts/{part}`, `PUT …/parts/order`, KAN-107), `SetMassStatusAction` (`PUT /api/masses/{mass}/status`, KAN-110 : statut du programme, qui remplace le partage de KAN-11), `ShowPublicMassAction` et `ShowPublicMassLyricsAction` (`GET /api/public/masses/{uuid}` et `/parts/{part}`, sans connexion, KAN-11, par UUID depuis KAN-105), `ResolveLegacyMassLinkAction` (`GET /api/public/masses/{token}` : ancien lien de partage vers l'UUID, KAN-105) ; toutes les routes `/api/masses/{mass}` désignent la messe par son UUID (KAN-105), composition : `AssignSongToMassPartAction`, `RemoveSongFromMassPartAction` (`PUT` et `DELETE /api/masses/{mass}/parts/{part}/song`, KAN-7), `SetMassPartSectionOrderAction` (`PUT /api/masses/{mass}/parts/{part}/sections`, KAN-17), `BuildMassProgramAction` (`GET /api/masses/{mass}/program`, KAN-5) et `GenerateMassPptxAction` (`GET /api/masses/{mass}/pptx`, KAN-19) (tous les éléments depuis KAN-112 : refrain du psaume, annonces et prières cochées « Projeter »), diapositives enregistrées (KAN-124) : `ShowMassSlidesAction`, `RefreshMassSlideAction`, `KeepMassSlideAction`, `DeleteMassSlideAction`, `ResetMassSlidesAction` (`/api/masses/{mass}/slides`), retouches depuis l'éditeur (KAN-125) : `UpdateMassSlideAction` (`PUT /api/masses/{mass}/slides/{slide}`), ordre des diapositives (KAN-126) : `CreateMassSlideAction`, `MoveMassSlideAction`, `RestoreMassSlideAction` (`POST /api/masses/{mass}/slides`, `…/slides/{slide}/move` et `…/restore`), images des diapositives (KAN-127) : `StoreMassSlideImageAction`, `OpenMassSlideImageAction` (`POST /api/masses/{mass}/slide-images`, `GET …/slide-images/{image}`) |
| **Compte** | `RegisterUserAction` (`POST /api/register`), `LoginAction` et `LogoutAction` (`POST /api/auth/login` et `/api/auth/logout`), `VerifyEmailAction` et `ResendEmailVerificationAction` (vérification de l'adresse), `SendPasswordResetLinkAction` et `ResetPasswordAction` (`POST /api/password/forgot` et `/api/password/reset`, KAN-85 : mot de passe oublié), connexion par Google et par Facebook (KAN-2) : `ListSocialProvidersAction`, `StartSocialLoginAction`, `CompleteSocialLoginAction`, `RegisterWithSocialAccountAction`, `LinkSocialAccountByTicketAction` (`/api/auth/providers`, `/api/auth/{provider}/redirect` et `/callback`, `/api/auth/social/register` et `/link`), comptes liés : `ListSocialAccountsAction`, `StartSocialLinkAction`, `CompleteSocialLinkAction`, `UnlinkSocialAccountAction` (`/api/me/social-accounts`), `LinkSocialIdentityAction` (règles communes de liaison), `OpenSocialSessionAction` (jeton de connexion émis compte verrouillé) |
| **Préférences** | `ShowPreferencesAction`, `UpdatePreferencesAction` (`GET` et `PATCH /api/me/preferences`, KAN-103 : informations de la liste du répertoire, thème, taille du texte des paroles) |
| **Membres & rôles** | `ListMembersAction` (`GET /api/members?search=&voice=&page=`, 20 par page, `page` bornée à 100 000 comme la liste des rôles : voir « Rôles (KAN-35) »), `CreateUser`, `AssignRole`, `AssignMassRole`, `AssignVoiceAction` (`PUT /api/members/{member}/voice`, KAN-34 : pupitre seul, 422 sans fiche, type de voix effacé si le pupitre change ; KAN-116 : `type`), `ValidateMemberAction` (`POST /api/members/{member}/validate`) ; `{member}` et `{user}` sont l'UUID du compte, rôle « Bureau » au lieu de « Secrétaire » (KAN-113) ; commissions et droits (KAN-114) : `ListCommissionsAction`, `CreateCommissionAction`, `UpdateCommissionAction`, `DeleteCommissionAction`, `SetCommissionMembersAction`, `SetCommissionRightsAction` (`/api/commissions`), `ListRoleRightsAction`, `SetRoleRightsAction` (`/api/roles`), `ShowCurrentUserAction` (`GET /api/me` avec `rights`) ; types de voix de chaque pupitre (KAN-116) : `ListVoiceTypesAction`, `CreateVoiceTypeAction`, `UpdateVoiceTypeAction`, `DeleteVoiceTypeAction` (`/api/voice-types`) ; externes (KAN-115 : famille, invités, musiciens, sans compte) : `ListExternalsAction`, `CreateExternalAction`, `UpdateExternalAction`, `DeleteExternalAction` (`/api/externals`) |
| **Événements** | `ListEventsAction` (`GET /api/events?period=upcoming\|past&type=&page=`, KAN-118 : « À venir » et « Passés »), `GetEventAction` (`GET /api/events/{event}`, KAN-118 : fiche pour tout membre), `CreateEventAction` (`POST /api/events`, KAN-12 ; KAN-117 : type et lieu en table, responsable), `UpdateEventAction`, `SetEventCancellationAction` et `DeleteEventAction` (`PUT /api/events/{event}`, `PUT …/cancellation`, `DELETE /api/events/{event}`, KAN-117), `ListEventTypesAction` et `SaveEventTypesAction` (`GET` et `PUT /api/event-types`, KAN-117), `ListPlacesAction`, `SavePlaceAction`, `DeletePlaceAction` (`/api/places`, KAN-117) ; `{event}` est l'UUID de l'événement depuis KAN-117, inscriptions (KAN-119) : `SaveOwnSubscriptionAction`, `CancelOwnSubscriptionAction` (`PUT /api/events/{event}/subscription` et `…/subscription/cancellation`), `ListEventSubscriptionsAction` (`GET /api/events/{event}/subscriptions`), `ListAttendanceOverviewAction` (`GET /api/events/attendance-overview`, KAN-12 : choix de l'événement en trois groupes), `ListEventAttendancesAction` (`GET /api/events/{event}/attendances`, KAN-12 : liste de saisie des présences), `RecordAttendancesAction` (`PUT /api/events/{event}/attendances`, KAN-12 : liste complète des présents, synchronisée), `GetOwnAttendanceHistoryAction` (`GET /api/me/attendances`, KAN-22 : historique de présence du membre connecté), `ListEventHistoryAction` (`GET /api/events/{event}/history`, KAN-123 : historique des modifications, écrit par `EventHistoryService`) |
| **Classements** | `GetAttendanceRankingAction` (`GET /api/rankings/attendance`, KAN-3 et KAN-122 : Top 7 de la présence aux répétitions depuis janvier 2023), `GetAnimationRankingAction` (`GET /api/rankings/animation`, KAN-26 : Top 3 de l'animation), `BuildRankingAction` (rangs et départage, commun aux classements), `SetMassAnimatorsAction` (`PUT /api/masses/{mass}/animators`, KAN-26 : animateurs d'une messe) |
| **Documentation** | `ListDocumentsAction`, `ShowDocumentAction`, `CreateDocumentAction`, `UpdateDocumentInfoAction`, `UpdateDocumentContentAction`, `ReplaceDocumentFileAction`, `SetDocumentPublicationAction`, `DeleteDocumentAction`, `OpenDocumentFileAction`, `ExportDocumentPdfAction` (`/api/documents`), `ListDocumentCategoriesAction`, `SaveDocumentCategoryAction`, `DeleteDocumentCategoryAction` (`/api/document-categories`) |
| **Cotisations** | `ListEventDuesAction`, `RecordDuesPaymentAction`, `CancelDuesPaymentAction` (`GET /api/events/{event}/dues`, `POST …/dues/payments`, `PUT …/dues/payments/{payment}/cancellation`, KAN-120 : tableau des cotisations d'un événement, paiements annulés sans être effacés), `ListMyDuesAction` (`GET /api/me/dues`, KAN-120 : « Mes cotisations ») ; remplacent `CreateEventPayment` et `RecordUserPayment` |

---

### Rôles (KAN-35)

- « Gestion des rôles » (US-25) : `ListUsersWithRolesAction` (`GET /api/users?search=&page=`, 20 par page, rôle de
  chaque compte et `meta.role_counts`) et `AssignRoleAction` (`PUT /api/users/{user}/role`, `{ role }`).
- `page` est bornée à 100 000 dans `ListUsersRequest` et `ListMembersRequest` (422 « La page demandée est trop
  grande. »), comme `ListSongsRequest` (répertoire, KAN-18) : sans borne, `PHP_INT_MAX` passait la validation et le
  décalage de la page (`forPage`, `array_slice`) n'était plus un entier, d'où une erreur 500. Règles, messages et
  lecture de `page` sont communs aux listes paginées (membres, rôles, historique des imports, répertoire, et les
  événements « Déjà saisis » de KAN-12) : trait `ValidatesPage` (`app/Http/Requests/Concerns/`), avec les mêmes messages
  partout (« La page doit être un nombre entier. », « … supérieure ou égale à 1. », « La page demandée est trop
  grande. »). `ListPageTest` vérifie les cinq routes ensemble ; une nouvelle liste paginée reprend ce trait.
  **Vérifié** : `ManageRolesTest` et `ListMembersTest` (page 100 000 vide, 100 001 et `PHP_INT_MAX` refusées ; ces
  tests finissaient en 500 avant la borne), sous SQLite et PostgreSQL, et contre le back de dev (les deux routes).
- Même borne pour l'historique des imports (`ListUsersImportsRequest`, `GET /api/users/import?page=`, paginé en SQL).
  Sans elle, pas d'erreur 500 : le Query Builder convertit le décalage (un flottant) en entier, modulo 2^64, donc la
  page renvoyée était arbitraire ; avec `PHP_INT_MAX`, le décalage valait 0 et la réponse donnait les premiers
  imports. **Vérifié** : `ListUsersImportsTest` (ce comportement constaté avant la borne sous SQLite et PostgreSQL,
  puis 422), et contre le back de dev.
- La fiche membre (`GET /api/members/{uuid}`, `UserRepository::findRecordById`) renvoie aussi `roles` : le
  bureau voit le rôle, seul l'admin peut le changer (front : ligne « Rôle » de la fiche).
- Trois rôles Spatie (`RoleName` : `admin`, `bureau`, ancien `secretaire` renommé par KAN-113, et `membre`), créés par
  `SyncRolesAction` (`RoleSeeder`, `app:deploy`). **Un seul rôle par compte** (`syncRoles`) ; `RoleName::highestOf()` donne le plus élevé pour les
  anciens comptes qui en ont plusieurs. Depuis KAN-114, les droits sont des permissions Spatie, données aux rôles et aux commissions : voir « Commissions et
  droits (KAN-114, lot 7) » ; le front se base sur `rights` de `GET /api/me`.
- Toutes les routes `/api/users` (hors import) sont **réservées à l'admin** (`UserPolicy`, appelée avec la classe
  pour que le 403 passe avant le 404). L'ancien `POST /api/users/{user}/roles`, sans contrôle de rôle, est supprimé.
- Garde-fous de `AssignRoleAction`, dans une transaction : le compte administrateur originel (`SUPER_ADMIN_MAIL`)
  garde le rôle Admin ; le dernier admin ne peut pas perdre le sien. Le verrou (ligne du rôle Admin, `lockRoleChanges`)
  est pris **avant** de lire le compte : deux changements simultanés passent l'un après l'autre. SQLite l'ignore :
  `ManageRolesTest` vérifie l'ordre des appels, et la requête `FOR UPDATE` quand la suite tourne sous PostgreSQL (CI).
- `meta.role_counts` ne compte que les comptes affichés (sans le compte originel), alors que la garde « dernier admin »
  compte le compte originel : avec lui et un seul autre admin, l'écran affiche « 1 admin » et cet admin peut quitter
  le rôle. Voulu : le compte originel est un vrai admin, masqué de la liste.

### Bureau et adresses des comptes (KAN-113, lot 7)

- Décisions du cadrage du lot 7 (4 décembre 2026) : le rôle « Secrétaire » devient **« Bureau »** (présidente, secrétaire,
  trésorier…), avec les mêmes droits ; le rôle est renommé, pas recréé, sans champ « fonction ». Un compte est désigné par
  un **UUID** dans les adresses, comme une messe (KAN-105) : son numéro se devine en comptant.
- **Rôle** : `RoleName::Bureau` (`bureau`) remplace `RoleName::Secretary` (`secretaire`). Migration `2026_12_04_000001` :
  la ligne du rôle `secretaire` est renommée (même identifiant, mêmes comptes) ; si `bureau` existe déjà à côté, ses comptes
  passent à `bureau` sans doublon et `secretaire` est supprimé avec ses permissions (aucune n'existait). Sans rôle
  `secretaire`, elle ne fait rien ; son `down()` fait l'inverse ; le cache de Spatie est vidé. `PUT /api/users/{uuid}/role`
  refuse désormais `secretaire` (422 « Le rôle doit être admin, bureau ou membre. ») ; `meta.role_counts` a la clé `bureau`.
  Les comptes de démonstration gardent leur adresse (`secretaire@scenarios.kantica.test`, rôle Bureau).
- **Modèle** : `users.uuid` (migration `2026_12_04_000002` : chaque compte existant en reçoit un, puis la colonne devient
  obligatoire et unique). `User` utilise `HasUuids` avec `uniqueIds()` = `['uuid']` (sans elle, l'UUID irait dans `id`) :
  un compte reçoit le sien à la création, d'où qu'il vienne (inscription, ajout par le bureau, import,
  `SyncSuperAdminAction`, fabriques). `id` reste la clé interne et celle des clés étrangères. **Une insertion hors du
  modèle** (`DB::table('users')->insert`, tests compris) doit fournir `uuid`.
- **Routes** : `/api/members/{member}` (fiche, modification, voix, validation) et `/api/users/{user}` (compte, rôle) prennent
  l'UUID (`whereUuid` : toute autre forme, le numéro compris, donne un 404 ; majuscules acceptées, comparées en minuscules).
  `Route::bind('member')` et `Route::bind('user')` (`AppServiceProvider`) le traduisent en identifiant par
  `UserRepository::idForUuid`, sans lever d'erreur : compte inconnu, 0, que les actions refusent ensuite (404) ; valeur qui
  n'est pas un UUID, 0 sans requête. Contrôleurs, requêtes et actions travaillent toujours sur l'identifiant. Comme pour les
  messes, **le `Route::bind` vaut pour toute route qui nomme `{member}` ou `{user}`** : une nouvelle route doit avoir la
  contrainte `whereUuid` et son action lire le compte (`findOrFail`). La validation d'un compte
  (`POST /api/members/{member}/validate`) appelle maintenant la Policy avec la classe (`UserPolicy::validate`) et
  `ValidateMemberAction` lit le compte : 403 avant tout 404, comme les autres routes des membres (la liaison du modèle
  répondait 404 avant le contrôle du rôle).
- **Lien de vérification de l'adresse** (`/api/email/verify/{user}/{hash}`, `VerifyEmailNotification`) : l'UUID du compte
  remplace son numéro ; la liaison implicite charge ensuite le `User`. Un lien envoyé avant le déploiement (numéro, valable
  60 minutes) répond 404 : la personne en redemande un depuis l'écran d'attente.
- Restent des numéros (décision du cadrage) : les identifiants de comptes dans les corps de requête (animateurs d'une messe,
  présences) et le rapport d'import.
- **Réponses** : `uuid` dans `UserResource` (compte connecté, fiche, création, inscription), `MemberListItemResource` (liste
  des membres) et `UserRoleResource` (gestion des rôles).
- Requêtes Bruno : `auth/register` range `memberUuid`, que `members/show`, `update`, `voice`, `validate` et
  `users/assign-role` utilisent ; rôle `bureau` partout.
- Les sections plus anciennes de ce fichier disent « secrétaire » : c'est le rôle Bureau depuis KAN-113.
- **Vérifié** : `MemberAddressTest` (9 tests : UUID à l'inscription et à l'ajout, dans `/api/me`, la liste des membres et la
  gestion des rôles ; routes par UUID et en majuscules, numéro refusé, export non pris pour une fiche ; UUID inconnu en 404
  pour le bureau et l'admin, en 403 pour un membre ; 404 de toutes les routes qui nomment `{member}` ou `{user}`, lues dans
  le routeur, pour un UUID inconnu avec un corps valide ; lien de vérification par UUID, lien signé avec le numéro ou un UUID
  inconnu en 404 ; valeur qui n'est pas un UUID jamais cherchée ; unicité ; migration des comptes existants),
  `BureauRoleMigrationTest` (4 : rôle renommé avec ses comptes et leurs droits, fusion sans doublon, rien sans rôle
  `secretaire`, retour arrière), tests des membres et des rôles passés aux UUID et au rôle `bureau` ; suite complète sous
  SQLite (1713 réussis, 14 ignorés) et sous PostgreSQL (1727 réussis), `pint --test` ; migrations jouées sur la base de dev
  (58 comptes, tous avec un UUID ; rôles admin, bureau, membre), appels réels : fiche par UUID et en majuscules 200, par
  numéro 404, UUID inconnu 404, membre 403, liste des membres avec `uuid`, `role_counts` avec `bureau`, rôle `secretaire`
  refusé, export 200. **Non vérifié** : la préprod Railway (après la fusion).
- **Préprod, 5 décembre 2026** : l'ancien code de `main`, démarré par erreur, y a recréé le rôle `secretaire`, sans compte ni
  droit ; la migration `2026_12_05_000100` le fond dans `bureau` avec la règle de celle-ci (voir « Source des services et
  incident du 5 décembre 2026 » dans « Déploiement »).

### Commissions et droits (KAN-114, lot 7)

- Décisions du cadrage du lot 7 (4 décembre 2026) : **huit droits**, neuf depuis « Documentation » (`App\Enums\PermissionName`, une permission Spatie
  chacun, garde `web`) : `manage_songs` (gérer le répertoire : chants, catégories, livrets, messes chantées, libellés des
  strophes), `upload_scores` (déposer des partitions : dépôt, masquage, retrait, partitions masquées visibles),
  `edit_masses` (modifier les messes : création, duplication, modification, éléments, composition, lectures, statut ;
  supprimer celles qu'on a créées), `configure_masses` (régler les messes : structure, heure habituelle, animateurs),
  `manage_members` (gérer les membres : liste, fiches, ajout, voix, validation, export, import), `manage_events` (gérer les
  événements : création, inscriptions), `record_attendances` (saisir les présences, pointage), `track_dues` (suivre les
  cotisations), `manage_documents` (gérer la documentation, donné à aucun rôle au départ). Les droits d'un compte sont **ceux de son rôle plus ceux de ses commissions** ; **l'admin les a tous,
  toujours**, sans permission enregistrée. Le front masque, le back refuse. Rôles, commissions et tableau des droits : admin
  seul.
- **Droits de départ** (`PermissionName::startingRoles`) : Membre = modifier les messes ; Bureau = tout sauf le répertoire,
  les partitions et la documentation. Ils reproduisent le fonctionnement d'avant. Étape « Droits » de `app:deploy` (`SyncPermissionsAction`,
  après « Rôles », aussi dans `RoleSeeder`) : crée les droits manquants, et un droit ne reçoit ses rôles de départ **qu'à sa
  création** (dans la même transaction) : un droit retiré par l'admin n'est jamais redonné au déploiement suivant. Un droit
  ajouté par une version future arrivera de même avec ses rôles de départ. Les permissions sont lues en base, jamais dans
  le cache de Spatie (`firstOrCreate`, `PermissionRepository::stored` pour les changements de droits), et ce cache est vidé
  une fois les transactions de l'étape validées (revue de la PR) : rempli de nouveau pendant le déploiement par une requête
  de l'ancien conteneur, il aurait gardé 24 heures une liste sans le dernier droit créé (seconde création tentée, ou droit
  existant refusé par une 500).
- **Modèle** (migration `2026_12_04_000003`) : `commissions` (`Commission`, nom unique de 50 caractères, sans responsable,
  aucune créée d'office), `commission_user` (un compte dans 0, 1 ou plusieurs commissions ; clés étrangères en cascade). Les
  droits d'un rôle sont dans `role_has_permissions`, ceux d'une commission dans `model_has_permissions` (type
  `App\Models\Commission`, trait `HasPermissions`, qui les retire quand la commission est supprimée). Le `down()` retire les
  droits des commissions avec leurs tables ; ceux des rôles restent.
- **Contrôle** : `App\Services\UserRightsService` (`has`, `of`) remplace les rôles dans les Policies (`SongPolicy`, dont
  `manageScores` pour les partitions, `SongCategoryPolicy`, `LibrettoPolicy`, `MassSettingPolicy`, `MassPolicy`,
  `MassPartTypePolicy`, `ChoirSettingPolicy`, `MemberProfilePolicy`, `EventPolicy`, `UserPolicy`). Les droits d'un compte se
  lisent en **une requête** (`PermissionRepository::namesForUser` : par le rôle ou par une commission ; un ancien compte à
  plusieurs rôles n'a que les droits du plus élevé, celui qu'affichent « Gestion des rôles » et sa fiche, revue de la PR), puis sont gardés pour
  cette instance du compte (`WeakMap`, service enregistré en `scoped`) : une réponse qui contrôle un droit par ligne
  (partitions de chaque chant d'une messe composée, coordonnées de chaque ligne de la liste des membres) ne relit rien.
  Chaque requête HTTP charge son compte à neuf : un droit retiré compte dès la requête suivante. `forget()` vide cette
  mémoire après chaque changement (droits d'un rôle ou d'une commission, membres, suppression d'une commission, rôle d'un
  compte). **Dans les tests**, `Sanctum::actingAs($user)` garde la même instance d'une requête à l'autre : après un
  changement écrit directement en base, reprendre `$user->fresh()`.
- Restent des règles de rôle : la lecture (trois rôles), les routes `/api/users` (« Gestion des rôles », admin), la
  suppression de toute messe par l'admin, la voix de sa propre fiche une fois validé (admin, aucun droit ne la couvre),
  l'historique des imports (l'admin voit tous les imports, les autres les leurs).
- **Changements de comportement** (décisions du cadrage) : les partitions passent de l'admin au droit « déposer des
  partitions » ; l'inscription (`POST /api/events/{event}/subscribe`), le pointage (`POST /api/events/{event}/check-in`) et
  les cotisations (`/api/events/{event}/payments`, `/dues` depuis KAN-120), ouverts jusqu'ici à tout compte validé, sont réservés aux droits « gérer
  les événements », « saisir les présences » et « suivre les cotisations » jusqu'au lot 8 (`{event}` limité à 18 chiffres
  sur ces routes, 403 avant tout 404 ; de même sur `GET /api/events/{event}`, où `/api/events/abc` donnait une 500, revue de
  la PR). La liste des membres (`GET /api/members`) s'ouvre aussi au droit « régler les
  messes », qui y choisit les animateurs d'une messe (KAN-26), **sans les coordonnées** (`phone` et `contact_mail` absents,
  `MemberProfilePolicy::viewContacts`) ; fiches, export et import restent à « gérer les membres ».
- **Routes** (porte `manage-rights`, `RightsPolicy` : admin seulement, même un compte qui a les huit droits reçoit un 403) :
  - `GET /api/commissions` : par nom sans casse ni accents, chacune `{id, name, rights, members}` (`rights` dans l'ordre de
    `PermissionName`, `members` `{id, uuid, first_name, last_name}` triés comme la liste des membres) ; quatre requêtes quel
    que soit leur nombre ;
  - `POST /api/commissions` (`{name}`, 201, sans membre ni droit), `PUT /api/commissions/{commission}` (renommage, membres et
    droits gardés), `DELETE /api/commissions/{commission}` (204 ; ses membres perdent ses droits) ;
  - `PUT /api/commissions/{commission}/members` (`member_ids`, liste complète, 1000 au plus ; membres de la liste de saisie
    des présences, comme les animateurs : 422 « Membre inconnu : … ») et `PUT /api/commissions/{commission}/rights`
    (`rights`, liste complète ; 422 « Ce droit n'existe pas. », « Un droit est choisi deux fois. ») ;
  - `GET /api/roles` (`[{name, rights, editable}]` : admin, bureau, membre ; l'admin a tous les droits et `editable` faux) et
    `PUT /api/roles/{role}/rights` (`bureau` ou `membre` ; `admin` ou un autre nom : 404).
  `{commission}` limité à 18 chiffres ; une commission inconnue donne un 404 avant la validation (lue par la requête).
  Chaque changement verrouille d'abord la commission, ou le rôle (`findByIdForUpdate`, `findRoleForUpdate`) : deux
  changements passent l'un après l'autre (`syncPermissions` retire puis ajoute). Nom unique sans casse ni accents
  (`CommissionRepository::isNameTaken`, index `commissions_name_unique` en filet, course convertie en 422 « Cette commission
  existe déjà. »).
- **Réponses** : `GET /api/me` (`ShowCurrentUserAction`, `CurrentUserResource`) ajoute `rights`, les noms des droits du
  compte dans l'ordre de `PermissionName` (tous pour l'admin, `[]` sans rôle) ; la fiche d'un membre (`UserResource`,
  `UserRepository::findRecordById` : lecture, modification, voix, ajout) ajoute `commissions` (`[{id, name}]`, par nom).
- Requêtes Bruno `commissions/*` (liste, ajout, renommage, membres, droits, droits des rôles, suppression) et `auth/me`.
- Les sections plus anciennes de ce fichier décrivent les accès par rôle (« admin », « bureau et admin », « trois rôles »
  pour une écriture) : depuis KAN-114, chaque écriture passe par le droit correspondant, et les droits de départ
  reproduisent ces accès. De même, « `check-in` n'a aucun contrôle de rôle » (Présences, KAN-12) ne vaut plus.
- **Vérifié** (branche `feature/kan-114-commissions-droits`) :
  - tests : `CommissionsTest` (liste triée avec droits et membres en quatre requêtes, ajout, renommage, suppression, nom
    unique sans casse ni accents, membres et droits, listes invalides, 403 pour le bureau et le membre même avec les huit
    droits, 404, course du nom convertie en 422, verrou sous PostgreSQL), `UserRightsTest` (chaque droit ouvre sa route par
    une commission et par un rôle, les autres droits ne l'ouvrent pas, l'admin les a tous ; `rights` de `/api/me` ; cumul ;
    départ ou suppression d'une commission ; droit retiré d'un rôle ; changement de rôle ; routes auparavant ouvertes ;
    liste des membres sans coordonnées pour « régler les messes » ; commissions de la fiche ; droits lus une fois par
    requête ; compte à plusieurs rôles limité aux droits du plus élevé ; `GET` et `PUT /api/roles` : réponse exacte, ordre
    des droits, 404 pour `admin` et un autre nom, 422, 403 pour le bureau et le membre ; `/api/events/abc` et un numéro de
    20 chiffres en 404), `SyncPermissionsTest` (droits de départ, droit retiré jamais redonné, droit manquant recréé, cache
    de Spatie périmé pendant l'étape), `CommissionsMigrationTest` (aucune commission créée, `down()` puis `up()`) ;
  - suite complète après la revue : 1799 tests sous SQLite (15 sautés : verrous de PostgreSQL), 1814 sous PostgreSQL ;
    `vendor/bin/pint --test` ;
  - base de dev : migration et `app:deploy` (« Droits » : 8 créés) ; appels réels par jetons de test (admin, bureau,
    membre) : `/api/me` (les 8 droits, les 6 du bureau, `edit_masses`), `/api/roles`, 403 des commissions pour le bureau et
    le membre ; commission créée, doublon « vérif kan-114 » et membre inconnu refusés ; membre ajouté, puis droits donnés :
    il reçoit `manage_songs` et `upload_scores` en plus de `edit_masses`, et `POST /api/libretti` lui répond 422 (validation)
    et non plus 403 ; commissions de sa fiche ; droit inconnu refusé ; `PUT /api/roles/admin/rights` 404 ; inscription,
    pointage et cotisations refusés au membre (403) ; suppression (204) : il revient à `edit_masses` et `POST /api/libretti`
    lui est refusé.
- **Non vérifié** : la préprod Railway (après la fusion).

### Pupitres et types de voix (KAN-116, lot 7)

- Décisions du cadrage du lot 7 (4 décembre 2026) : à l'écran et dans les messages, **« pupitre »** remplace « voix » et
  « groupe de voix » pour S, A, T, B ; une fiche peut porter, dans son pupitre, un **type de voix**, choisi dans une liste
  propre à chaque pupitre que l'admin complète et corrige. Listes de départ (`VoicePart::startingTypes`) : Soprano et Ténor,
  Léger, Lyrique, Dramatique ; Alto, Mezzo-soprano, Alto, Contralto ; Basse, Baryton, Basse chantante, Basse profonde. Le type
  est saisi par qui gère les membres, jamais par le membre lui-même. Le code et l'API gardent leurs noms (`voice_groups`,
  `voices`, `voice_group`, `voice`) : seuls les textes changent, comme pour le vocabulaire du répertoire (KAN-94).
- **Modèle** : les anciennes voix précises (`voices` : S1, S2, A1…, jamais proposées à l'écran) deviennent les types de voix,
  avec leurs identifiants. Migration `2026_12_04_000004` : chaque pupitre reçoit ses types de départ s'il ne les a pas déjà
  (sans casse ni accents : un « alto » existant n'est pas doublé) ; S1, S2… qu'aucune fiche ne porte sont retirées, les autres
  restent des types, que l'admin renomme ou retire ; index unique `voices_group_name_unique` (`vocal_group_id`, `name`). Elle
  s'arrête avant tout changement, en les listant, s'il existe deux voix de même nom dans un pupitre. Son `down()` retire
  l'index et les types de départ qu'aucune fiche ne porte, puis recrée S1, S2… de chaque pupitre. Sur une base neuve, l'étape
  « Pupitres et types de voix » de `app:deploy` (`SyncVoicesAction`, ancienne « Groupes de voix et voix ») donne à un pupitre
  ses types de départ **à sa création seulement** : un type retiré ou renommé par l'admin n'est jamais recréé, et S1, S2… ne
  sont plus créées.
- **Routes** (`VoiceTypeController`, `VoicePolicy` appelée avec la classe : 403 avant tout 404 ; `{voiceType}` limité à 18
  chiffres) :
  - `GET /api/voice-types` (droit « gérer les membres », qui choisit le type sur la fiche) : les quatre pupitres dans l'ordre
    S, A, T, B, chacun `{voice_group, types: [{id, name, members_count}]}`, les types dans l'ordre de création (listes de
    départ, puis ajouts de l'admin) ; deux requêtes ;
  - `POST /api/voice-types` (`{voice_group, name}`, 201, dernière place du pupitre), `PUT /api/voice-types/{voiceType}`
    (`{name}` : les fiches gardent le type sous son nouveau nom) et `DELETE /api/voice-types/{voiceType}` (204 : les fiches
    qui le portaient le perdent, leur pupitre reste) : **admin seul** (`VoicePolicy::manage`, règle de rôle : même un compte
    qui a les huit droits reçoit un 403). Nom de 50 caractères au plus, unique dans son pupitre sans casse ni accents
    (« leger » refusé si « Léger » existe ; « Léger » permis en Soprano comme en Ténor ; `VoiceRepository::isTypeNameTaken`),
    index unique en filet, course convertie en 422 « Ce type de voix existe déjà dans ce pupitre. ». Renommage et suppression
    verrouillent le type (`findTypeForUpdate`) ; un type inconnu donne un 404 avant la validation (lu par la requête).
- **Fiche d'un membre** :
  - `PUT /api/members/{member}/voice` (`AssignVoiceAction`, « Attribuer le pupitre ») reçoit `type`, le nom du type dans le
    pupitre envoyé, ou `null` pour le retirer (422 « Ce type de voix n'existe pas dans le pupitre choisi. ») ; sans la clé
    `type`, comportement de KAN-34 : le type reste si le pupitre ne change pas, il est effacé sinon ;
  - `PUT /api/members/{member}` et `POST /api/members` : `voice` porte le type (nom, facultatif), comme l'ancienne voix
    précise ; sans clé `voice` à la modification, le type reste tant que le pupitre ne change pas ;
  - le type est lu dans la transaction qui écrit la fiche, verrouillé en partage (`VoiceTypeService`, `FOR SHARE`) : retiré ou
    renommé par l'admin entre la validation et l'écriture, 422 « Ce type de voix vient d'être retiré ou renommé : rechargez la
    fiche. » (sur `voice`, ou `type` pour l'attribution), et sa suppression attend que la fiche soit écrite ; un type gardé
    (clé absente) qui vient d'être retiré est simplement perdu ;
  - la fiche du membre lui-même (`PUT /api/me/profile`, inscription) n'a plus de type : une clé `voice` encore envoyée (écran
    d'avant KAN-116) est ignorée, et le type reste tant que le pupitre ne change pas. Le pupitre suit la règle d'avant
    (`UserPolicy::updateOwnVoice`) ; refus : « Votre pupitre ne peut être modifié que par le bureau ou un administrateur. ».
  - Réponses inchangées : `voice_group` (pupitre) et `voice` (type, ou `null`) dans la fiche (`MemberProfileResource`), la
    liste des membres (`MemberListItemResource`) et la liste de saisie des présences (`EventAttendanceResource`).
- **Textes** : messages de validation (« Le pupitre est obligatoire. », « Le pupitre doit être S, A, T ou B. », « Le type de
  voix doit être un texte. »…) ; export, colonnes « Pupitre » et « Type de voix », rappel « 9 choristes · tous les pupitres »
  ou « 3 choristes · pupitre Ténor » (`VoicePart::label`) ; modèle d'import, en-tête « Pupitre » au lieu de « Voix »
  (l'import reconnaît les deux ; « Pupitre manquant : … », « Pupitre « X » non reconnu : … »).
- Jeux de données : `MemberReferenceSeeder` et `MemberScenarioSeeder` posent des types de départ (Lyrique, Contralto, Léger).
- Requêtes Bruno `members/voice-types`, `voice-types-create` (range `voiceTypeId`), `voice-types-update`,
  `voice-types-delete` ; `members/voice` (`type`), `update`, `create` et `me/profile-put` mises à jour.
- Les sections plus anciennes de ce fichier disent « voix » ou « groupe de voix » pour le pupitre, et « voix précise » pour
  le type de voix.
- **Vérifié** (branche `feature/kan-116-pupitres-types-de-voix`) :
  - tests : `VoiceTypesTest` (19 : listes par pupitre avec `members_count`, requêtes constantes, lecture par le droit « gérer
    les membres », écriture par l'admin seul, ajout en dernier, nom unique dans le pupitre sans casse ni accents, saisies
    invalides, 50 caractères, renommage gardé par les fiches, suppression retirée des fiches, 404, course convertie en 422,
    seule la violation de l'index du nom reconnue, type retiré avant l'écriture d'une fiche refusé ou perdu, verrous sous
    PostgreSQL), `VoiceTypesMigrationTest` (6 : état d'avant, voix inutilisées retirées et types de départ ajoutés, pas de
    doublon, arrêt sur un doublon, nom unique par pupitre, retour arrière), `VoicePartTest`, `AssignVoiceTest`,
    `UpdateMemberProfileTest`, `CreateMemberTest`, `UpdateOwnProfileTest` (type envoyé par le membre ignoré, type effacé
    quand son pupitre change), `ListMembersTest`, `ShowMemberTest`, `ExportMembersTest`, `ImportUsersTest`,
    `DeployCommandTest`, `ScenarioDatasetsTest` ;
  - suite complète sous SQLite (1846 réussis, 16 ignorés : verrous de PostgreSQL) et sous PostgreSQL (1862 réussis),
    `vendor/bin/pint --test` ;
  - base de dev : migration jouée (S1, S2, A1, A2, T1, T2, B1, B2 gardées, toutes portées par des fiches ; types de départ
    ajoutés à chaque pupitre) ; appels réels par jetons de test (admin, bureau, membre) : listes 200 pour le bureau et
    l'admin, 403 pour le membre ; ajout et renommage refusés au bureau (403) ; doublon sans casse refusé, même nom accepté
    dans un autre pupitre ; renommage ; type inconnu 404 ; pupitre et type attribués (fiche et liste montrent le type), type
    d'un autre pupitre refusé sur `type` ; `members_count` ; suppression, la fiche garde son pupitre sans type ; `voice`
    ignoré sur `/api/me/profile` ; export CSV (« Pupitre », « Type de voix ») et PDF ; modèle d'import (en-tête « Pupitre »).
- **Non vérifié** : la préprod Railway (après la fusion).
- **Préprod, 5 décembre 2026** : l'ancien code de `main`, démarré par erreur, y a recréé S1, S2, A1, A2, T1, T2, B1 et B2,
  qu'aucune fiche ne porte ; la migration `2026_12_05_000100` les retire avec la règle de celle-ci (voir « Source des
  services et incident du 5 décembre 2026 » dans « Déploiement »).

### Externes (KAN-115, lot 7)

- Décisions du cadrage du lot 7 (4 décembre 2026) : un **externe** est une personne de l'entourage de la chorale qui n'en est
  pas membre (famille d'un membre, invité, musicien), **sans compte, ni mot de passe, ni pupitre**. Mot « Externe » ; **nom et
  type** (Famille, Invité, Musicien) obligatoires ; **prénom, membre de rattachement et téléphone** facultatifs ; pas d'adresse
  mail. Gérés par qui gère les membres ; listés dans l'onglet Membres et sur la fiche du membre de rattachement ; choisis dans
  les inscriptions et les présences au lot 8.
- **Modèle** (migration `2026_12_04_000005`) : `externals` (`External`) : `last_name` et `first_name` (100 caractères, comme
  le nom et un prénom d'un compte), `type` (`App\Enums\ExternalType` : `family`, `guest`, `musician`), `member_id` (clé
  étrangère vers `users`, `nullOnDelete`, indexée : un compte supprimé laisse ses externes, sans rattachement), `phone` (30
  caractères, texte libre comme le téléphone d'une fiche). `User::externals()`. Aucun externe n'est créé d'office.
- **Routes** (`ExternalController`, `ExternalPolicy` : droit « gérer les membres », `UserRightsService`, pour les quatre ;
  contrôlé sur la route avec la classe, 403 avant tout 404 ; `{external}` limité à 18 chiffres) :
  - `GET /api/externals?search=&type=&page=` (`ListExternalsAction`) : 20 par page, par nom puis prénom sans casse ni accents
    (`ExternalSortKey`) ; recherche de tous les mots dans le nom et le prénom (sans casse ni accents, 100 caractères au plus) ;
    filtre `type`. Tri, recherche et pagination en PHP, comme la liste des membres. `meta.externals_count` (tous les externes)
    et `meta.type_counts` (`[{type, count}]`, dans l'ordre Famille, Invité, Musicien, sans tenir compte de la recherche ni du
    filtre). `page` bornée par `ValidatesPage` (`ListPageTest` : huit routes) ;
  - `POST /api/externals` (201), `PUT /api/externals/{external}` (fiche complète : un champ facultatif absent ou vide est
    effacé) et `DELETE /api/externals/{external}` (204). Corps : `last_name`, `first_name`, `type`, `member_id` (identifiant du
    compte, comme les membres d'une commission), `phone` ; une autre clé (`mail`, `password`, `voice_group`) est ignorée.
    Messages en français (« Le nom est obligatoire. », « Le type doit être Famille, Invité ou Musicien. »…). Un externe inconnu
    donne un 404 avant la validation (lu par la requête). Modification et suppression verrouillent l'externe
    (`ExternalRepository::findByIdForUpdate`).
- **Membre de rattachement** : un membre de la liste de saisie des présences (actif ou en attente, jamais le compte
  administrateur originel), comme les membres d'une commission ; sinon 422 sur `member_id` (« Le membre de rattachement
  n'existe pas ou ne fait pas partie de la chorale. »). Contrôlé dans la transaction qui écrit l'externe, compte verrouillé en
  partage (`ExternalMemberService`, `MemberRepository::lockAttendeeForShare`, `FOR SHARE`) : un compte supprimé entre la
  validation et l'écriture donne ce 422 plutôt qu'une erreur 500 sur la clé étrangère. La modification verrouille le membre
  avant l'externe : la suppression d'un compte verrouille le compte puis efface le rattachement de ses externes, et dans
  l'ordre inverse les deux s'attendraient l'une l'autre (aucune route ne supprime de compte aujourd'hui).
- **Réponses** : `ExternalResource` (`id`, `last_name`, `first_name`, `type`, `phone`, `member` : `{id, uuid, first_name,
  last_name}` ou null) ; la fiche d'un membre (`UserResource`, `UserRepository::findRecordById` : lecture, modification, voix,
  ajout) ajoute `externals` (`[{id, last_name, first_name, type, phone}]`, par nom puis prénom).
- Requêtes Bruno `externals/*` (liste, ajout qui range `externalId`, modification, suppression) ; `members/show` teste
  `commissions` et `externals`.
- **Vérifié** (branche `feature/kan-115-externes`) :
  - tests : `ExternalsTest` (33 : liste triée au format exact, pagination, recherche sans casse ni accents, filtre et
    `type_counts`, trois paramètres invalides, requêtes constantes, droits (admin et bureau ; membre refusé sur les quatre
    routes, identifiant inconnu compris ; membre qui a « gérer les membres » par une commission), invité et compte en attente,
    ajout minimal et complet, clés ignorées sans compte créé, treize saisies invalides à l'ajout et à la modification, membre
    de rattachement inconnu ou compte originel refusés et compte en attente accepté, modification qui remplace et efface,
    404, suppression, fiche du membre, compte supprimé qui laisse l'externe, verrous et leur ordre sous PostgreSQL : la
    modification verrouille le membre avant l'externe, dans l'ordre de la suppression d'un compte), `ListPageTest` ;
  - suite complète sous SQLite (1879 réussis, 17 ignorés : verrous de PostgreSQL) et sous PostgreSQL (1896 réussis),
    `vendor/bin/pint --test` ;
  - base de dev : migration jouée ; appels réels par jetons de test (bureau, membre ; supprimés ensuite, externes d'essai
    supprimés) : liste 200 pour le bureau, 403 pour le membre sur les quatre routes ; ajout complet (201, membre de
    rattachement avec son UUID, `mail` ignoré), ajout minimal (nom nettoyé, prénom null) ; type « membre » et membre inconnu
    refusés (422, messages en français) ; fiche du membre avec son externe ; recherche « ZAFY elie », filtre `musician` et
    `type_counts` ; modification qui efface prénom, téléphone et rattachement ; suppression 204 puis 404.
- **Non vérifié** : la préprod Railway (après la fusion).

### Ajout d'un membre : nom et prénom seuls obligatoires (correction hors ticket, 5 décembre 2026)

- Demande de l'utilisateur : à l'ajout d'un membre (`POST /api/members`, KAN-89), seuls le **nom** et le **prénom** restent
  obligatoires ; tout le reste de la fiche devient facultatif, **l'email compris** (son choix : un membre peut être ajouté
  sans adresse). Les règles sont communes (`MemberRecordRequest`) : la modification de la fiche par le bureau
  (`PUT /api/members/{member}`) suit. La fiche que le membre remplit lui-même (`PUT /api/me/profile`, inscription,
  « Modifier ma fiche ») **garde ses règles** (`UpdateOwnProfileRequest` inchangée : téléphone obligatoire, pupitre selon
  `UserPolicy::updateOwnVoice`).
- **Règles** (`MemberRecordRequest`) : `last_name` et `first_name` obligatoires (100 caractères) ; tous les autres champs
  `nullable`, avec les mêmes bornes : pupitre, téléphone, date et lieu de naissance (une date de naissance donnée reste
  complète), adresse, date d'adhésion, sacrements (bloc, date et lieu), contact d'urgence (bloc, liens, nom, numéro : plus de
  « au moins un lien »). Un type de voix sans pupitre est refusé (`Rule::prohibitedIf`, 422 sur `voice` « Choisissez d'abord
  le pupitre de ce type de voix. »). Plus de message « est obligatoire » hors du nom et du prénom ; chaque champ texte a son
  message de longueur en français.
- **Écriture** (`SaveMemberRecordAction`) : la ligne du profil est **toujours écrite**, même vide : la fiche existe
  (`profile.completed` vrai) et « Attribuer le pupitre » (`PUT /api/members/{member}/voice`) s'ouvre pour un membre ajouté
  sans pupitre (`MemberProfileRepository::changeVoiceGroup` donne le pupitre à une fiche qui n'en a pas : `<>` n'est jamais
  vrai face à NULL, d'où le `whereNull`). Un sacrement sans date ni lieu n'a pas de ligne (la ligne existante est
  supprimée), un sacrement à moitié rempli est gardé ; de même pour le contact d'urgence sans lien, nom ni numéro
  (`relationship` vaut null sans lien). Le PUT reste complet (`UpdateMemberProfileRequest`) : une valeur vide ou `null`
  efface, le pupitre et son type compris. Les clés obligatoires jusqu'ici (`voice_group`, `phone`, `birth_date`,
  `birth_place`, `address`, `adhesion_date`, `baptism`, `first_communion`, `confirmation`, `emergency_contact`, et les clés de
  ces blocs quand le bloc est envoyé) doivent toujours être envoyées : absentes, 422 « Il manque le pupitre : envoyez toute la
  fiche (null pour effacer une valeur). », comme le refus d'avant (revue de la PR : sinon un client qui les oublie, un écran
  d'avant la correction par exemple, effacerait la fiche sans le dire). L'ajout ne les exige pas (rien à effacer). Un autre
  champ facultatif absent est effacé, comme avant ; seule exception inchangée, `voice` absent (type gardé tant que le pupitre
  ne change pas ni ne part).
- **Email facultatif** (`CreateMemberRequest`) : `mail` `nullable` (vide lu comme null par `ConvertEmptyStringsToNull`),
  toujours unique et en minuscules quand il est donné. Sans adresse : compte actif et vérifié (rôle membre), mot de passe
  aléatoire que personne ne connaît, **aucune invitation** (`MemberInvitationMail` ne part qu'avec une adresse) et aucune
  connexion possible (connexion et mot de passe oublié passent par l'adresse). Aucune route ne modifie l'email d'un compte :
  l'adresse ne peut pas être ajoutée ensuite.
- **Migration** `2026_12_05_980001` : `users.mail`, `user_profiles.voice_group_id` et `user_emergency_contacts.contact_name`
  deviennent nullables (les autres colonnes de la fiche l'étaient déjà) ; l'index unique de `mail` reste (PostgreSQL et SQLite
  y acceptent plusieurs NULL). Son `down()` s'arrête avant tout changement, en les listant, s'il existe des comptes sans
  adresse, des fiches sans pupitre ou des contacts d'urgence sans nom.
- **Comptes sans email ailleurs** : `mail` et `contact_mail` à null dans les réponses (`UserResource`, fiche, liste des
  membres, `UserRoleResource`). Les filtres qui écartent le compte administrateur originel (`SUPER_ADMIN_MAIL`) gardent les
  comptes sans email (`mail != …` n'est jamais vrai face à NULL : `whereNull` ajouté dans `MemberRepository::registered`,
  `UserRepository::members` et `allWithRoles`) : liste des membres, export (cellule vide), « Gestion des rôles », saisie des
  présences et choix des membres ; `isSuperAdmin` est faux sans email ; `User::routeNotificationForMail`,
  `getEmailForPasswordReset` et `getEmailForVerification` acceptent null (Laravel n'envoie rien).
- **Vérifié** (branche `fix/ajout-membre-champs-facultatifs`) :
  - tests : `CreateMemberTest` (ajout avec nom et prénom seuls, sans email ni invitation ; membre relu, complété puis revidé ;
    adresse vide rangée à null et plusieurs comptes sans adresse ; compte sans email sans connexion possible ; type de voix
    refusé sans pupitre), `UpdateMemberProfileTest` (seuls nom et prénom obligatoires ; fiche vidée jusqu'aux noms ; sacrement
    ou contact sans valeur retiré, à moitié rempli gardé ; pupitre retiré avec son type ; après la seconde revue : chaque clé
    obligatoire jusqu'ici, de la fiche ou d'un bloc envoyé, refusée absente, seule ou toutes ensemble, sans rien écrire),
    `ImportUsersTest` (après la seconde revue : membres sans adresse retrouvés par leur nom, aucune adresse réservée, import
    réussi à côté), `AssignVoiceTest` (pupitre donné à
    une fiche qui n'en a pas), `ListMembersTest`, `ExportMembersTest`, `ManageRolesTest` et `EventAttendancesTest` (compte sans
    email ni pupitre listé, compté, exporté avec des cellules vides, rôle changé, coché présent),
    `MemberRecordOptionalFieldsMigrationTest` (colonnes facultatives ; retour arrière arrêté en listant les fiches, puis
    colonnes obligatoires et migration rejouée ; après la revue de la PR : `change()` redéfinissant toute la colonne, et
    reconstruisant la table sous SQLite, clés étrangères et index des trois tables, dont la clé du pupitre vers
    `voice_groups` et l'unicité de l'email, identiques après le retour en arrière comme après la migration, et toujours
    appliqués par la base), `ValidateMemberTest` (après la revue : un membre ajouté sans email est déjà actif, sa validation
    ne change rien ; un compte en attente sans adresse, qu'aucune route ne crée, est validé sans erreur et sans mail, par le
    vrai canal de notification) ;
  - suite complète sous SQLite (2281 réussis, 26 ignorés) et sous PostgreSQL (2307 réussis), `vendor/bin/pint --test` ;
    après la revue, ces deux fichiers sous SQLite et PostgreSQL (13 réussis) ; après la seconde revue, suite complète de
    nouveau sous SQLite (2285 réussis, 26 ignorés) et sous PostgreSQL (2311 réussis) ;
  - base de dev : migration jouée ; appels réels par jetons de test (bureau, admin ; supprimés ensuite, avec les membres
    d'essai) : ajout avec nom et prénom seuls (201, sans invitation), refus attendus (422), modification (200), export CSV et
    « Gestion des rôles » avec un compte sans email ; écrans du front contre ce back (section « Ajout d'un membre » de
    `kantica-front/CLAUDE.md`). Après la seconde revue (jeton du bureau et membre d'essai, supprimés ensuite) : PUT avec le
    nom et le prénom seuls refusé (422, dix clés citées), PUT au format du front 200, PUT sans `voice_group` ou sans le lieu
    du baptême refusé (422) et fiche relue inchangée.
- **Limites** : l'import Excel exige toujours une adresse (hors de cette correction) ; un membre ajouté avec une adresse mais
  une fiche incomplète devra remplir les champs obligatoires de sa propre fiche s'il l'ouvre (règles inchangées). Aucun
  contrôle des homonymes à l'ajout (revue de la PR) : l'import écarte une ligne dont le nom et les prénoms existent déjà, l'ajout
  à la main ne l'a jamais fait, et sans email plus rien n'arrête un membre ajouté deux fois ; un avertissement qu'on peut passer
  demanderait un écran de confirmation, laissé à une suite. Un membre ajouté sans adresse reste sans accès (choix de
  l'utilisateur : compte sans connexion ni invitation) ; lui en donner une plus tard demanderait une route (contrôle
  d'unicité, invitation), laissée à une suite (revue de la PR).
- **Non vérifié** : la préprod Railway (après la fusion).

### Mot de passe oublié (KAN-85, lot 7)

- Décisions du cadrage du lot 7 (4 décembre 2026) : un **lien par mail**, valable **60 minutes** et qui ne sert qu'une fois ;
  **même réponse** que l'adresse ait un compte ou non ; le nouveau mot de passe suit **les règles de l'inscription** (8
  caractères au moins, majuscule, minuscule, chiffre, caractère spécial : `Password::defaults()`, et sa confirmation) ; un
  compte **en attente** de validation peut aussi s'en servir. Sans connexion.
- **Mécanisme** : le gestionnaire de réinitialisation de Laravel (`Password::broker()`, `passwords.users` de
  `config/auth.php`, inchangé) : jeton aléatoire de 64 caractères, rangé haché (bcrypt) dans `password_reset_tokens`, un par
  compte (une nouvelle demande remplace le lien précédent), une demande par minute et par compte au plus (la suivante ne crée
  rien, la réponse ne change pas). Il fait durer chaque demande au moins 200 ms, et chaque refus du nouveau mot de passe aussi
  (`Timebox`) : le temps de réponse ne dit pas si l'adresse a un compte. Protection d'appoint : l'inscription dit déjà qu'une
  adresse est prise (« Cette adresse email est déjà utilisée. »).
- **Migration** `2026_12_05_000001` : la colonne `mail` de `password_reset_tokens` devient `email`, nom écrit en dur dans
  `DatabaseTokenRepository` (la table, créée avec `mail` comme `users`, n'avait jamais servi). La valeur rangée reste l'adresse
  du compte (`User::getEmailForPasswordReset`, colonne `mail`).
- **Routes** (`PasswordResetController`, sans connexion) :
  - `POST /api/password/forgot` (`SendPasswordResetLinkAction`, `ForgotPasswordRequest`) : `{mail}` ; 200 « Si un compte
    existe avec cette adresse, un lien pour choisir un nouveau mot de passe vient d'y être envoyé. » dans tous les cas
    (adresse inconnue et demande trop rapprochée comprises) ; 422 seulement pour une adresse absente, mal formée ou de plus de
    255 caractères (messages en français). L'adresse est comparée comme à la connexion : espaces autour retirés
    (`TrimStrings`), casse exacte ;
  - `POST /api/password/reset` (`ResetPasswordAction`, `ResetPasswordRequest`) : `{mail, token, password,
    password_confirmation}` ; 200 « Votre mot de passe a été modifié. Vous pouvez vous connecter. ». Mot de passe refusé : 422
    sur `password`, avec les messages de l'inscription (trait `ValidatesNewPassword`, `app/Http/Requests/Concerns/`, que
    `RegisterRequest` reprend), et le lien reste valable. Jeton faux, expiré ou déjà servi, adresse sans compte : le même 422
    sur `token` (« Ce lien de réinitialisation n'est plus valable : demandez-en un nouveau. »). Lien incomplet (adresse ou
    jeton absents ou mal formés) : 422 « Ce lien de réinitialisation n'est pas valide : demandez-en un nouveau. » ;
  - le nouveau mot de passe est enregistré, **les jetons de connexion du compte sont supprimés** (toutes ses sessions se
    ferment, `UserRepository::resetPassword`) et le jeton du lien est retiré, dans une transaction. Aucun jeton de connexion
    n'est rendu : la personne se connecte ensuite ;
  - limites d'appels : 5 demandes par minute (`throttle:5,1,password-forgot`), 10 essais de nouveau mot de passe
    (`throttle:10,1,password-reset`), chacune avec son compteur : sans le préfixe, `throttle:5,1` partagerait celui de
    l'inscription.
  - **depuis KAN-2**, un nouveau mot de passe **délie aussi les comptes Google et Facebook** du compte, et **vérifie son
    adresse** si elle ne l'était pas ; quand il a délié quelque chose, la réponse le dit (« Votre mot de passe a été modifié.
    Par sécurité, les comptes Google et Facebook liés à votre compte ont été déliés : vous pourrez les lier de nouveau. Vous
    pouvez vous connecter avec votre mot de passe. »). Voir « Connexion par Google et par Facebook (KAN-2) ».
- **Mail** (`ResetPasswordNotification`, mise en file et **chiffrée** dans la file : `ShouldBeEncrypted`, le jeton n'est
  jamais lisible dans la table `jobs`) : objet « Réinitialisez votre mot de passe Kantica », gabarit
  `resources/views/mail/password-reset.blade.php`, bouton « Choisir un nouveau mot de passe » vers
  `{KANTICA_FRONT_URL}/reset-password?token=…&mail=…` (écran « Nouveau mot de passe » du front), durée de validité lue dans
  `auth.passwords.users.expire`. L'adresse du front vient de la configuration (`kantica.front_url`), jamais de la requête : un
  en-tête `Host` ou `Origin` forgé enverrait sinon le lien, avec son jeton, vers un autre site.
- **Variable** `KANTICA_FRONT_URL` (adresse publique du front, sans barre finale ; `http://localhost:5173` par défaut, le
  serveur Vite du poste de développement) : définie sur la préprod depuis le 5 décembre 2026 (voir « Déploiement »). Tant
  qu'aucun SMTP n'est configuré (`MAIL_MAILER=log`), le mail part dans les logs, lien compris.
- **Hors ticket** : gabarit commun des mails Markdown publié (`resources/views/vendor/mail/html/message.blade.php` et
  `text/message.blade.php`) : pied « © 2026 Kantica. Tous droits réservés. » au lieu de « All rights reserved. », et le logo de
  l'en-tête mène au front (`kantica.front_url`) au lieu de l'API (`app.url`). Il vaut pour tous les mails Markdown
  (invitation, vérification de l'adresse, compte validé, mot de passe oublié). Restent en anglais, dans les mails de
  vérification de l'adresse et de compte validé (modèle `notifications::email` de Laravel) : « Regards, » et la phrase de
  secours sous le bouton.
- Requêtes Bruno `auth/password-forgot` et `auth/password-reset` (le jeton, lu dans le mail, va dans la variable
  `resetToken` ; sans elle, la seconde requête est sautée).
- Limites relevées, non corrigées (hors ticket) : le back ne déclare aucun proxy de confiance (`trustProxies`, absent de
  `bootstrap/app.php`) ; derrière le proxy de Railway, les compteurs par adresse IP (`throttle`) seraient alors communs à
  toutes les personnes, ces deux routes comme l'inscription et les lectures publiques. La connexion (`POST /api/auth/login`)
  n'a aucune limite d'appels.
- **Vérifié** (branche `feature/kan-85-mot-de-passe-oublie`) :
  - tests : `PasswordResetTest` (26 : lien vers le front pour une adresse connue, jeton rangé haché ; même réponse sans rien
    envoyer pour une adresse inconnue ; compte en attente ; adresse comparée comme à la connexion ; seconde demande dans la
    minute sans envoi, puis lien remplacé ; cinq adresses invalides ; mail mis en file, chiffré, en français ; nouveau mot de
    passe enregistré et sessions fermées ; lien servi une fois ; valable à 59 minutes, refusé à 61 ; faux jeton, jeton d'un
    autre compte et adresse inconnue avec le même refus ; sept mots de passe refusés comme à l'inscription, lien toujours
    valable ; lien incomplet ; compteur propre à chaque route ; colonne `email` de la migration et son retour arrière),
    `MailLayoutTest` (2 : pied en français dans les deux versions, logo vers le front), `RegisterTest` (messages du mot de
    passe, désormais partagés) ;
  - suite complète sous SQLite (1907 réussis, 17 ignorés : verrous de PostgreSQL) et sous PostgreSQL (1924 réussis),
    `vendor/bin/pint --test` ;
  - base de dev : migration jouée ; appels réels (compte d'essai, supprimé ensuite avec ses jetons) : demande pour une adresse
    connue et pour une adresse inconnue, même réponse 200, une seule tâche en file, chiffrée (aucun champ `token` lisible) ;
    adresse mal formée 422 ; mail lu dans `storage/logs/laravel.log` (objet, textes en français, lien vers
    `http://localhost:5173/reset-password?token=…&mail=…`, pied « Tous droits réservés. ») ; faux jeton, mot de passe trop
    court et confirmation différente refusés (422), puis bon jeton 200 et même lien une seconde fois 422 ; connexion avec
    l'ancien mot de passe 401, avec le nouveau 200 ; session ouverte puis nouvelle réinitialisation : `GET /api/me` 200 avant,
    401 après, aucun jeton de connexion restant.
- **Test instable corrigé après la fusion** (la CI de `develop` a échoué, rien n'a été déployé) : « seconde demande dans la
  minute » échouait environ 4 fois sur 10 (8 sur 20 en local). L'heure du lien est enregistrée sans les fractions de seconde :
  quand la demande et le saut de 59 secondes tombent de part et d'autre d'une seconde, la minute de Laravel est déjà passée et
  un second lien part. Le test fige l'heure sur une seconde pleine (`freezeSecond()`) : 0 échec sur 30 (SQLite) et sur 10
  (PostgreSQL). Tout test qui compte des secondes après une écriture en base doit faire de même.
- **Vérifié en préprod** (5 décembre 2026, après la fusion) : migration jouée au démarrage (journal du déploiement),
  `POST /api/password/forgot` sans corps 422, `POST /api/password/reset` avec un faux lien 422 et le message sur `token`.
- **Non vérifié** : en préprod, un lien réel vers le front (aucune demande faite pour une adresse connue depuis que
  `KANTICA_FRONT_URL` y est définie) ; un envoi réel (aucun SMTP configuré).

### Connexion par Google et par Facebook (KAN-2)

- Décisions du cadrage (6 décembre 2026, validé par l'utilisateur) : la connexion et l'inscription passent aussi par
  **Google** et par **Facebook** ; un compte Google ou Facebook **se lie à un compte Kantica existant** ; **jamais de fusion
  silencieuse** : un compte existant n'est lié qu'après une confirmation de la personne, avec son mot de passe quand le
  fournisseur ne fait pas foi pour son adresse ; un compte créé par un fournisseur suit le parcours d'une inscription (**en
  attente de validation** par le bureau, fiche à remplir) ; un compte garde **au moins un moyen de connexion**. Le ticket ne
  citait que Facebook, et Socialite : Google est ajouté, et les clients sont écrits à la main sur `Http` (Socialite passe par
  Guzzle, que `Http::fake()` et `Http::preventStrayRequests()` ne voient pas, et apporte trois dépendances).
- **Mécanisme** : OAuth 2.0, flux « code d'autorisation » **par redirection de la page**, sans SDK du fournisseur. L'API est
  sans session (jeton Bearer) : le fournisseur renvoie le navigateur sur **un écran du front**
  (`{KANTICA_FRONT_URL}/auth/{provider}/callback`, `SocialProviders::redirectUri`, construite d'après la configuration et
  jamais d'après la requête), qui transmet le code et le `state` à l'API.
  - **`state`** (`SocialStateStore`) : 48 caractères aléatoires créés par l'API, gardés dix minutes en cache avec le
    fournisseur, l'intention (`SocialIntent` : `login` ou `link`), le compte pour une liaison, l'adresse de retour, le
    vérificateur PKCE et le nonce. Il ne sert qu'une fois, que le retour soit accepté ou non, et seulement à la demande
    qui l'a créé : même fournisseur, même intention, même compte. De deux retours arrivés ensemble avec le même `state`,
    un seul l'obtient : une marque posée par `Cache::add`, atomique, comme pour le ticket (`Cache::pull` lit puis efface
    en deux temps ; troisième revue de la PR). La clé du cache est son empreinte SHA-256.
    **Le front garde le `state` reçu et le compare à celui qui revient** : l'API, sans session, ne sait pas quel navigateur
    a fait la demande, et c'est ce contrôle qui empêche de faire entrer quelqu'un dans le compte d'un autre.
  - **PKCE** (S256, `App\Support\Pkce`) : toujours envoyé à Google ; à Facebook seulement si `FACEBOOK_PKCE` est vrai (Meta
    ne le documente que pour sa variante OpenID Connect).
  - **Ticket** (`SocialTicketStore`) : une identité qu'aucun compte ne porte encore attend quinze minutes en cache, sous 64
    caractères aléatoires remis à l'écran. L'identité vérifiée ne repasse jamais par le navigateur ; cinq mots de passe
    faux détruisent le ticket. **Il n'ouvre qu'une session** (`SocialTicketStore::consume`, une marque posée par
    `Cache::add`, atomique ; revue de la PR) : de deux demandes de liaison arrivées ensemble, une seule reçoit un jeton,
    l'autre un 422 `SOCIAL_TICKET_INVALID` dont le message dit que le compte est lié et qu'on entre avec le fournisseur
    (`SocialAuthException::ticketAlreadyUsed`, troisième revue de la PR : quand le ticket se révèle déjà servi, la
    liaison est faite, par l'une ou par l'autre). Le ticket est consommé après la liaison, et non réservé avant : il
    reste valable après un refus (mot de passe faux, mot de passe demandé, 409), sans chemin de libération à tenir, et
    la personne corrige sa saisie, ou lie un autre compte, sans repasser par le fournisseur.
  - `state` et ticket s'écrivent dans le cache, donc par la connexion de la base (`CACHE_STORE=database`) : **ne jamais les
    appeler dans une transaction qui peut être annulée** (un `state` consommé reviendrait, un essai manqué ne serait pas
    compté, un ticket consommé resservirait).
  - Aucun jeton du fournisseur n'est gardé. Ni code, ni jeton, ni secret ne sont journalisés : un refus du fournisseur
    journalise son statut et son type d'erreur (`Log::warning`), jamais son message, qui peut citer la requête.
- **Fournisseurs** (`App\Enums\SocialProvider` : `google`, `facebook` ; `App\Services\Social\`) : proposés seulement quand
  leurs deux clés sont définies (`SocialProviders::isEnabled`, `config/services.php`). Sans clés, un fournisseur n'existe pas
  pour l'application : boutons masqués (`GET /api/auth/providers`), routes en 404.
  - **Google** (`GoogleClient`) : OpenID Connect, portées `openid email profile`, `nonce`, `prompt=select_account` (sur un
    appareil partagé, le compte Google ouvert n'est pas pris d'office). L'identité est lue dans le jeton d'identité rendu
    par l'échange du code : reçu directement de Google en HTTPS, en réponse à une requête qui porte le secret, il est tenu
    pour authentique sans contrôle de sa signature (guide OpenID Connect de Google) ; émetteur, destinataire, expiration,
    nonce et identifiant sont contrôlés. **Google ne fait foi pour l'adresse** (`emailTrusted`) que si elle est vérifiée et
    se termine par `@gmail.com`, ou vient d'un domaine Google Workspace (`hd`) : un compte Google créé avec l'adresse d'un
    autre service ne prouve pas qu'on tient cette boîte.
  - **Facebook** (`FacebookClient`) : Facebook Login, API Graph `v27.0` (`FACEBOOK_GRAPH_VERSION`), permissions
    `public_profile` et `email`, `auth_type=rerequest` pour redemander une adresse refusée. Le code est échangé en POST (le
    secret n'est dans aucune adresse), le profil lu sur `/me` avec `appsecret_proof`. L'identifiant rendu est propre à
    l'application. L'adresse peut manquer, et Facebook ne dit pas si elle est vérifiée : **il ne fait jamais foi**.
  - Rien n'est tenu pour acquis dans leurs réponses (`ReadsProviderValues`) : textes nettoyés et bornés à 255 caractères ;
    une adresse mal formée, trop longue ou de forme rare (partie locale entre guillemets, domaine en adresse IP) est lue
    comme absente. Elle est reprise dans des mails écrits en Markdown, où `"[cliquez](https://…)"@exemple.com` deviendrait
    un lien.
- **Modèle** : `user_social_accounts` (`UserSocialAccount`, migration `2026_12_06_200001`) : `user_id` (cascade), `provider`,
  `provider_user_id` (255), `email` et `name` (pour l'affichage, rafraîchis à chaque connexion), et deux index uniques :
  `(provider, provider_user_id)`, une identité n'est liée qu'à un compte, et `(user_id, provider)`, un compte n'a qu'un compte
  lié par fournisseur. **Un compte se reconnaît à l'identifiant chez le fournisseur, jamais à l'adresse.** Migration
  `2026_12_06_200002` : `users.password` devient facultatif (un compte créé par un fournisseur n'en a pas) et
  `users.facebook_id` (petit entier du MCD, jamais lu ni écrit, où l'identifiant d'un compte Facebook ne tiendrait pas) est
  retirée ; son `down()` s'arrête avant tout changement, en les listant, s'il existe des comptes sans mot de passe.
- **Routes sans connexion** (`SocialAuthController`) :
  - `GET /api/auth/providers` : `{data: ["google", "facebook"]}`, les fournisseurs proposés ;
  - `POST /api/auth/{provider}/redirect` (`StartSocialLoginAction` ; `{rerequest}` facultatif, pour Facebook) : `{url,
    state}`, l'adresse du fournisseur où envoyer le navigateur ;
  - `POST /api/auth/{provider}/callback` (`CompleteSocialLoginAction`, `{code, state}`) : identité déjà liée,
    `{status: "authenticated", token}` (un compte en attente reste en attente ; le jeton est émis compte verrouillé, voir
    « Preuve relue compte verrouillé ») ; sinon **rien n'est créé ni lié** :
    `{status: "confirmation_required", ticket, provider, identity: {email, name}, account_exists, link_without_password,
    can_register}` (`SocialLoginResultResource`, sans enveloppe `data`, comme la connexion). `account_exists` : un compte
    porte l'adresse, sans tenir compte de la casse ; `link_without_password` : le fournisseur fait foi pour elle ;
    `can_register` : l'adresse existe et aucun compte ne la porte ;
  - `POST /api/auth/social/register` (`RegisterWithSocialAccountAction`, `{ticket}`) : 201 `{token, user}`, comme
    l'inscription. Compte en attente, rôle Membre, **sans mot de passe**, adresse en minuscules, nom et prénoms repris du
    fournisseur (la personne les corrige sur sa fiche) ; adresse vérifiée si le fournisseur fait foi, sinon le mail de
    vérification part. Refusé sans adresse (422), et si un compte porte déjà l'adresse (409 : il se lie, il ne se double
    pas) ;
  - `POST /api/auth/social/link` (`LinkSocialAccountByTicketAction`, `{ticket, mail?, password?}`) : `{token}`. Avec
    l'adresse et le mot de passe du compte (422 sur `password`, « Adresse email ou mot de passe incorrect. ») : le compte
    est cherché **sans tenir compte de la casse de l'adresse**, le compte exact d'abord
    (`UserRepository::findByMailIgnoringCase`, comme `account_exists` ; relecture du front : l'écran propose l'adresse
    rendue par le fournisseur, qui peut différer par la casse de celle du compte, et son bon mot de passe était refusé),
    et le mot de passe reste la preuve ; sans eux, seulement si le fournisseur fait foi pour l'adresse du compte (la
    personne l'a confirmé à l'écran), sinon 422 `SOCIAL_PASSWORD_REQUIRED`. **Les mots de passe faux sont aussi comptés par adresse visée** (revue
    de la PR) : un ticket s'obtient à volonté avec son propre compte Google ou Facebook, et la limite d'appels de la route
    compte par adresse IP. Dix mots de passe faux en quinze minutes pour une adresse, quels que soient les tickets
    (`RateLimiter`, clé : l'empreinte de l'adresse en minuscules) : elle attend la fin du délai, même avec le bon mot de
    passe (429 `SOCIAL_TOO_MANY_ATTEMPTS`, en-tête `Retry-After`, « Trop de mots de passe faux pour cette adresse :
    réessayez dans 13 minutes. En attendant, connectez-vous à Kantica avec votre mot de passe (ou « Mot de passe
    oublié »), puis liez votre compte Google depuis « Comptes liés », dans votre profil. » : le message donne le chemin
    qui reste ouvert, quelqu'un d'autre ayant pu épuiser les essais de cette adresse). Ce refus ne compte
    ni ne détruit le ticket ; le bon mot de passe remet le compteur à zéro ; une adresse sans compte est comptée de même,
    et son mot de passe est haché aussi (`Hash::make`, comme pour un compte sans mot de passe) : ni le refus ni la durée
    de la réponse ne disent si l'adresse a un compte.
- **Routes du compte connecté** (`SocialAccountController`, groupe `account.active` : compte validé, adresse vérifiée) :
  - `GET /api/me/social-accounts` (`ListSocialAccountsAction`) : une ligne par fournisseur proposé, `{provider, available,
    linked, email, name, linked_at, can_unlink}` (`SocialAccountResource`) ; un fournisseur sans clés n'est listé que s'il
    porte encore un compte lié, pour qu'on puisse le délier ;
  - `POST /api/me/social-accounts/{provider}/redirect` et `…/callback` (`StartSocialLinkAction`,
    `CompleteSocialLinkAction`) : le même aller-retour ; le `state` ne vaut que pour le compte qui l'a demandé, et un
    `state` de liaison ne sert jamais à la connexion (ni l'inverse). La session vaut preuve : pas d'autre confirmation.
    Réponse : la liste ;
  - `DELETE /api/me/social-accounts/{provider}` (`UnlinkSocialAccountAction`) : la liste ; 409 quand c'est le dernier moyen
    de connexion (`can_unlink` faux), 404 sans compte lié.
  `{provider}` est contraint à `google` ou `facebook` : un autre nom, ou une autre casse, donne un 404.
- **Règles de liaison** (`LinkSocialIdentityAction`, compte verrouillé par `UserRepository::findForUpdate` : ses moyens de
  connexion changent l'un après l'autre) :
  - une identité liée ailleurs n'en change jamais d'elle-même (409 `SOCIAL_IDENTITY_ALREADY_LINKED`) ; un compte n'a qu'un
    compte lié par fournisseur (409 `SOCIAL_PROVIDER_ALREADY_LINKED`) ; en cas de course, les index uniques font foi ;
  - liaison prouvée par le mot de passe ou par la session, quand le fournisseur fait foi pour l'adresse du compte : une
    adresse jamais vérifiée devient vérifiée ;
  - **liaison prouvée par le fournisseur seul, sur un compte dont l'adresse n'a jamais été vérifiée**
    (`UserRepository::takeOverUnverified`) : son mot de passe, ses jetons de connexion et ses comptes déjà liés sont
    retirés, et l'adresse devient vérifiée. Quelqu'un a pu créer le compte avec l'adresse d'un autre, en attendant qu'il s'y
    connecte. La reprise passe avant la règle « un compte par fournisseur » : un compte Google lié par cette personne ne
    doit pas interdire au titulaire de l'adresse d'y entrer ;
  - le compte reçoit un mail à chaque liaison et à chaque déliaison.
- **Preuve relue compte verrouillé** (revue de la PR) : tout changement des moyens de connexion d'un compte, et tout jeton
  émis par un fournisseur, se fait compte verrouillé, la preuve relue. La preuve (`App\Enums\SocialLinkProof` : `Password`,
  `Session`, `Provider`) est vérifiée avant le verrou, et le hachage du mot de passe ou l'échange avec le fournisseur
  durent : un nouveau mot de passe, la reprise du compte ou une déliaison ont pu passer entre-temps, qui retirent ce qui
  permettait d'y entrer. Sans relecture, celui qu'on vient d'écarter du compte y liait son identité, ou gardait un jeton,
  juste après.
  - `LinkSocialIdentityAction` relit la preuve sur la ligne verrouillée : le mot de passe vérifié est toujours celui du
    compte (sinon 422 sur `password`, « Adresse email ou mot de passe incorrect. », le refus d'un mot de passe faux) ; le
    jeton de la session existe toujours (`UserRepository::sessionIsOpen`, sinon 401) ; pour le fournisseur seul, l'adresse
    dont il fait foi est comparée à celle du compte verrouillé ;
  - `OpenSocialSessionAction` émet le jeton de connexion dans une transaction, compte verrouillé, seulement si l'identité
    est toujours liée à ce compte : à la connexion par une identité liée (déliée au même instant, la réponse devient
    `confirmation_required`) et après une liaison par ticket (422 `SOCIAL_TICKET_INVALID`, la personne recommence) ;
  - `UnlinkSocialAccountAction` relit la session de même : fermée pendant qu'elle attendait le verrou, elle ne délie rien
    et ne ferme aucune session (401) ;
  - `sessionIsOpen` répond vrai sans jeton enregistré à relire (compte qui ne vient pas d'une requête, jeton simulé de
    `Sanctum::actingAs` dans les tests) : un test de cette règle passe un vrai jeton (`withToken`).
- **Garder un moyen de connexion** (`SocialProviders::leavesLoginMethod`) : une adresse avec un mot de passe, ou un autre
  compte lié dont le fournisseur est proposé. Un compte créé par Google qui veut un mot de passe passe par « Mot de passe
  oublié ».
- **Reprendre un compte** (durcissements décidés pendant le développement, à la relecture des parcours d'attaque) :
  - **un nouveau mot de passe (KAN-85) délie tous les comptes Google et Facebook du compte**, et la réponse le dit
    (`PasswordResetController::RESET_AND_UNLINKED`). Le lien du mail prouve qu'on tient la boîte du compte ; rien ne dit qui
    avait lié ces comptes. « Mot de passe oublié » suffit ainsi à reprendre un compte, comme avant KAN-2 ; ils se lient de
    nouveau ensuite, en une confirmation pour Google sur une adresse Gmail, avec le mot de passe sinon ;
  - il **vérifie aussi l'adresse** du compte si elle ne l'était pas (`UserRepository::resetPassword`) : sans cela, une
    liaison par Google seul retirerait ensuite le mot de passe que la personne vient de choisir ;
  - **délier ferme les autres sessions du compte** (`UserRepository::closeOtherSessions` ; celle de la requête reste) : un
    jeton de connexion n'expire pas de lui-même, quelqu'un entré par le compte délié resterait sinon connecté. La session
    de la requête est relue compte verrouillé (voir « Preuve relue compte verrouillé ») : de deux déliaisons arrivées
    ensemble depuis deux sessions, la seconde, dont la session vient d'être fermée par la première, ne délie plus rien.
- **Mails** (mis en file ; `resources/views/mail/social-account-linked.blade.php` et `social-account-unlinked.blade.php`) :
  `SocialAccountLinkedNotification` (« Un compte Google est lié à votre compte Kantica », bouton « Voir mes comptes liés »
  vers `{KANTICA_FRONT_URL}/profile/linked-accounts`, et comment reprendre la main si ce n'est pas soi) et
  `SocialAccountUnlinkedNotification` (« Un compte Google n'est plus lié à votre compte Kantica »).
- **Refus** (`App\Exceptions\SocialAuthException`, corps `{message, code}` ; les messages, en français, nomment le
  fournisseur et s'affichent tels quels) : 404 `SOCIAL_PROVIDER_DISABLED` ; 422 `SOCIAL_STATE_INVALID` (expiré, déjà servi,
  autre fournisseur, autre intention, autre compte) ; 503 `SOCIAL_PROVIDER_FAILED` (pas de réponse, code refusé, jeton
  d'identité refusé) ; 422 `SOCIAL_TICKET_INVALID` (expiré, cinq mots de passe faux, liaison retirée au même instant, ou
  déjà servi à ouvrir une session : le message dit alors que le compte est lié) ; 409 `SOCIAL_IDENTITY_ALREADY_LINKED` et
  `SOCIAL_PROVIDER_ALREADY_LINKED` ; 422 `SOCIAL_EMAIL_MISSING` ; 409 `SOCIAL_EMAIL_TAKEN` ; 422
  `SOCIAL_PASSWORD_REQUIRED` ; 404 `SOCIAL_ACCOUNT_NOT_LINKED` ; 409 `SOCIAL_LAST_LOGIN_METHOD` ; 429
  `SOCIAL_TOO_MANY_ATTEMPTS` (dix mots de passe faux pour une adresse sur `social/link`,
  avec `Retry-After`). Hors de cette exception : le 401 de Laravel (« Unauthenticated. ») quand la session d'une liaison
  ou d'une déliaison a été fermée pendant qu'elle attendait le verrou du compte.
  Limites d'appels, chacune avec son compteur : 60 par minute pour la liste des fournisseurs, 30 pour chaque `redirect` et
  chaque `callback`, 5 pour `social/register`, 10 pour `social/link`.
- **Variables** : `GOOGLE_CLIENT_ID` et `GOOGLE_CLIENT_SECRET` (client OAuth « Application Web » de Google Cloud),
  `FACEBOOK_CLIENT_ID` et `FACEBOOK_CLIENT_SECRET` (App ID et App Secret de l'application Meta for Developers) ;
  facultatives : `FACEBOOK_GRAPH_VERSION` (`v27.0` ; Meta retire chaque version environ deux ans après sa sortie) et
  `FACEBOOK_PKCE`. **Adresses de retour à déclarer telles quelles chez chaque fournisseur** :
  `{KANTICA_FRONT_URL}/auth/google/callback` et `/auth/facebook/callback` (en local `http://localhost:5173/…`, sur la
  préprod `https://kantica-front-preprod.up.railway.app/…`). Les secrets ne se commitent pas et ne quittent jamais le back.
- **Clés créées le 10 décembre 2026**, par l'utilisateur, sur ses propres comptes Google et Facebook (ceux de ses
  consoles ; d'autres propriétaires peuvent y être ajoutés : IAM du projet Google, rôles de l'application Meta). Les
  secrets sont dans le `.env` local du back et dans les variables du service `kantica-back` de la préprod, nulle part
  ailleurs :
  - **Google** : projet Google Cloud « Kantica » (`kantica-517318`), Google Auth Platform, audience externe en mode
    **« Testing »** : seuls les comptes inscrits comme utilisateurs test s'y connectent (« Audience », cent au plus ; un
    seul inscrit, celui de l'utilisateur). Client « Kantica (web) », de type « Application Web » (ID client
    `682704064855-2d05hpiklpjjhqlr8jpacrg0vsv53qf5.apps.googleusercontent.com`), avec trois adresses de retour : celle
    de la préprod, `http://localhost:5173/auth/google/callback` et la même sur le port 5175 (pile de travail de KAN-2).
    **Google n'affiche un secret qu'à sa création** : pour en ravoir un, « Add secret », sur la page du client, en crée
    un second, puis l'ancien se désactive et se supprime. Le client en porte deux au 10 décembre 2026 : celui des
    variables, et le premier, dont personne n'a gardé la valeur, à supprimer. Les portées `openid email profile` ne sont
    pas déclarées dans « Accès aux données » : la connexion passe sans cela ;
  - **Meta** : application « Kantica » de Meta for Developers (App ID `2181311069131173`), cas d'utilisation
    « Authentifier et demander les données des utilisateur(ice)s avec Facebook Login », permission `email` ajoutée,
    **non publiée** (mode développement) : seuls les comptes qui ont un rôle sur l'application s'y connectent (« Rôles
    dans l'application »). Adresse de retour déclarée : celle de la préprod. La console refuse `http://localhost…` dans
    cette liste, parce que ces adresses sont acceptées d'office en mode développement (son validateur d'adresse les dit
    pourtant « pas valides » : ne pas s'y fier). La publier demande la vérification de l'entreprise et le contrôle de
    l'application par Meta, une icône de 1024 × 1024, une adresse de politique de confidentialité, la suppression des
    données des utilisateurs et une catégorie (relevé dans la console) ;
  - **pour ouvrir la connexion à d'autres personnes** (recette comprise) : inscrire leur compte Google comme utilisateur
    test et leur donner un rôle sur l'application Meta, ou publier les deux. Pour une autre adresse du front
    (production), déclarer ses deux adresses de retour chez les fournisseurs et définir les quatre variables sur son
    back.
- Requêtes Bruno `auth/social-providers`, `social-redirect`, `social-callback`, `social-register`, `social-link` et
  `me/social-accounts`, `social-accounts-redirect`, `social-accounts-callback`, `social-accounts-unlink` (variables
  `socialProvider`, `socialState`, `socialCode`, `socialTicket` ; le code vient du navigateur, les requêtes qui en dépendent
  sont sautées sans lui).
- **Limites connues** :
  - le lien de vérification de l'adresse s'ouvre sans session (`GET /api/email/verify/{user}/{hash}`) : il prouve qu'on lit
    la boîte, pas qu'on a créé le compte. Un compte créé par quelqu'un d'autre avec l'adresse d'une personne, que cette
    personne vérifie en cliquant le lien puis rejoint par Google, garde le mot de passe de son créateur jusqu'à un
    « Mot de passe oublié ». Le mail « compte lié » dit comment reprendre la main ; lier la vérification à la session de qui
    a créé le compte serait la suite ;
  - le compteur par adresse de `social/link` ne vaut que pour cette route : la connexion (`POST /api/auth/login`) n'a
    toujours aucune limite d'appels ni hachage pour une adresse inconnue (limites relevées par KAN-85, hors ticket). Lui
    donner le même compteur, commun aux deux routes, serait la suite. Ce compteur permet aussi à quelqu'un de faire
    attendre l'adresse d'un autre sur cette route (dix mots de passe faux par quart d'heure) : la personne se connecte
    alors par son mot de passe et lie son compte depuis « Comptes liés », où la session vaut preuve, et le message du 429
    le lui dit. Seul un compte encore en attente de validation, qui n'ouvre pas « Comptes liés », attend la fin du
    délai. Compter par adresse et par adresse IP (proposé par la revue de la PR) n'a pas été retenu : derrière le proxy
    de Railway, toutes les personnes ont la même adresse IP, et ailleurs changer d'adresse IP rouvrirait le nombre
    d'essais que ce compteur borne ;
  - la connexion par mot de passe (`LoginAction`, antérieure à KAN-2) émet toujours son jeton hors du verrou du compte :
    quelqu'un qui connaît l'ancien mot de passe, et dont la demande arrive pendant qu'un nouveau mot de passe s'enregistre,
    peut garder une session. La même relecture (hachage relu compte verrouillé, jeton émis sous ce verrou) serait la
    suite, avec la limite d'appels de cette route ;
  - la connexion par mot de passe compare toujours l'adresse telle quelle, casse comprise, alors que la liaison ne tient
    plus compte de la casse. L'inscription ne refusant que l'adresse exacte, deux comptes peuvent ne différer que par
    la casse : à la liaison, l'adresse exacte désigne son compte, toute autre casse le plus ancien. Une adresse unique
    sans tenir compte de la casse (index sur `lower(mail)`, connexion comprise) serait la suite ;
  - les compteurs par adresse IP sont communs à toutes les personnes derrière le proxy de Railway (limite relevée par
    KAN-85, `trustProxies` absent) ;
  - une identité Facebook sans adresse ne crée pas de compte : la personne autorise son adresse (`rerequest`) ou lie un
    compte existant avec son mot de passe.
- **Vérifié** (branche `feature/kan-2-connexion-google-facebook`) :
  - tests (fournisseurs simulés par `Http::fake()`, trait `FakesSocialProviders` ; `Http::preventStrayRequests()` : aucun
    appel réel) :
    - `SocialLoginTest` (127) : fournisseurs proposés selon leurs clés ; adresse de départ de Google (`state`, nonce, PKCE)
      et de Facebook (`rerequest`, PKCE seulement si configuré), adresse de retour lue dans la configuration ; échange du
      code (secret, vérificateur, `appsecret_proof`) ; `state` inconnu, déjà servi, expiré ou d'un autre fournisseur ; jeton
      d'identité refusé à chaque contrôle manqué ; réponses inutilisables ; panne journalisée sans secret ; adresse mal
      formée ou porteuse de Markdown ignorée ; connexion d'une identité liée, reconnue à l'identifiant ; compte en attente ;
      rien de lié au retour du fournisseur ; pour quelles adresses Google fait foi, Facebook jamais ; création d'un compte
      (en attente, sans mot de passe, adresse vérifiée ou à vérifier, noms coupés, courses converties en refus) ; ticket
      (une fois, quinze minutes) ; liaison par Google seul et reprise d'un compte jamais vérifié, compte Google lié avant
      compris ; liaison par mot de passe, cinq essais, essais incomplets non comptés ; identité jamais déplacée, un compte par
      fournisseur ; compteur propre à chaque route ; après la revue : dix mots de passe faux font attendre une adresse quel
      que soit le ticket (bon mot de passe refusé, `Retry-After`, puis accepté le délai passé avec le même ticket), le
      ticket reste à un autre compte, adresse sans compte comptée de même, même compteur quelle que soit la casse de
      l'adresse, compteur remis à
      zéro par le bon mot de passe et après quinze minutes, un hachage par essai avec ou sans compte ; après la seconde
      revue, courses jouées juste avant le verrou du compte (`whileWaitingForTheAccount` du trait) : identité déliée
      pendant la connexion (aucune session, confirmation demandée), mot de passe changé pendant la liaison (422, rien de
      lié, le ticket sert encore avec le nouveau mot de passe), compte repris par le titulaire de l'adresse pendant la
      liaison de celui qui l'avait créé (422), liaison retirée avant l'ouverture de la session (aucun jeton), un ticket
      n'ouvre qu'une session, ticket encore valable après un refus et plus après une liaison ; après la relecture du
      front : compte trouvé quelle que soit la casse de l'adresse saisie, et, entre deux comptes qui ne diffèrent que par
      la casse, celui de l'adresse exacte, sinon le plus ancien (ces deux tests échouent sans la correction) ; après la
      troisième revue : de deux retours arrivés ensemble avec le même `state`, joués par un écouteur du cache
      (`CacheHit`) qui consomme le `state` juste après sa lecture, un seul passe et l'autre est refusé avant tout appel
      au fournisseur (ce test échoue avec `Cache::pull`) ; la demande de liaison écartée par un ticket déjà servi lit
      que le compte est lié (message exact comparé) ;
    - `SocialAccountsTest` (36) : liste, fournisseur sans clés listé tant qu'il porte un compte, dernier moyen de connexion
      gardé ; compte validé exigé ; liaison par la session, sans rien retirer au compte ; demande envoyée deux fois : une
      liaison, un mail ; `state` propre au compte et à l'intention ; déliaison, autres sessions fermées, aucune après un
      refus ; verrou du compte (sous PostgreSQL) ; compte supprimé ; mails en file, en français ; après la seconde
      revue (vrai jeton, `withToken`) : session fermée pendant la liaison (401, rien de lié), session fermée pendant la
      déliaison (401, rien de délié, aucune autre session fermée) ;
    - chacune de ces corrections retirée tour à tour (preuve relue, jeton sous verrou, ticket consommé, session relue à
      la déliaison), sept de ces tests échouent ;
    - `SocialAccountsMigrationTest` (6) : table et index uniques, mot de passe facultatif, colonne `facebook_id` retirée,
      retour arrière arrêté sur des comptes sans mot de passe, puis rejoué ;
    - `PkceTest` (2) ; `PasswordResetTest` (31, dont comptes déliés et annoncés, rien de délié après un refus, adresse
      vérifiée par un nouveau mot de passe, date d'une adresse déjà vérifiée gardée) ;
  - suite complète sous SQLite (2469 réussis, 28 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2497 réussis),
    `vendor/bin/pint --test` ; de nouveau après la fusion de `develop` (KAN-127) dans la branche : 2533 réussis et 29
    ignorés sous SQLite, 2562 réussis sous PostgreSQL ; après la revue, `tests/Feature/Auth` sous SQLite (212 réussis, 1
    ignoré) et sous PostgreSQL (213 réussis), `vendor/bin/pint --test` ; après la seconde revue et la relecture du front,
    suite complète sous SQLite (2550 réussis, 29 ignorés) et sous PostgreSQL (2579 réussis), `vendor/bin/pint --test` ;
    après la troisième revue, suite complète sous SQLite (2551 réussis, 29 ignorés) et sous PostgreSQL (2580 réussis),
    `vendor/bin/pint --test` ;
  - base de dev (copie `kantica_kan2`) : les deux migrations jouées ; sans clés, `GET /api/auth/providers` rend une liste
    vide, à travers le proxy du front.
- **Vérifié en préprod** (10 décembre 2026, après la fusion, aucune clé n'y étant configurée) : `/version.txt` =
  `efa6ecc`, CI de `develop` verte, workflow « Deploy » vert ; migrations `2026_12_06_200001` et `2026_12_06_200002`
  jouées au démarrage à 12 h 39 UTC (journal du déploiement) ; `GET /api/auth/providers` rend `{"data":[]}`, aussi à
  travers le proxy du front ; `POST /api/auth/google/redirect`, `/facebook/redirect` et `/google/callback` : 404
  `SOCIAL_PROVIDER_DISABLED` ; un autre nom de fournisseur ou une autre casse : 404 ; `POST /api/auth/social/register` et
  `/link` avec un faux ticket : 422 `SOCIAL_TICKET_INVALID` ; `GET /api/me/social-accounts` et sa déliaison sans jeton :
  401 ; `POST /api/auth/login` pour une adresse inconnue : 401, comme avant.
- **Vérifié avec les vrais Google et Facebook, en local** (10 décembre 2026 ; pile de travail à part, base
  `kantica_kan2`, front sur `http://localhost:5175`, navigateur et comptes de l'utilisateur, qui a fait lui-même chaque
  geste chez les fournisseurs) :
  - Facebook, première connexion : fenêtre de consentement de Facebook ouverte avec l'adresse de retour
    `http://localhost:5175/…`, retour, confirmation, compte créé : en attente, sans mot de passe, rôle membre, lié à
    `facebook` (identifiant de 16 chiffres), adresse rendue par Facebook et **non vérifiée**, mail de vérification en
    file. Tout cela sans `FACEBOOK_PKCE`, code échangé en POST, `/me` avec `appsecret_proof`, Graph `v27.0` ;
  - Facebook, reconnexion : Facebook redemande à chaque fois de continuer (« Vous vous êtes précédemment connecté(e) à
    Kantica avec Facebook »), puis session ouverte sur le même compte, reconnu à son identifiant, sans doublon ;
  - Google, liaison depuis « Comptes liés » (`POST /api/me/social-accounts/google/callback`) : ligne `google` créée
    (identifiant de 21 chiffres, adresse, nom), compte inchangé, mail « Un compte Google est lié à votre compte » ; puis
    déliaison (`DELETE /api/me/social-accounts/google`) : ligne retirée, session gardée, mail « n'est plus lié » relu
    dans le journal ;
  - Google, première connexion : page « Sélectionnez un compte » de Google (`prompt=select_account`, PKCE S256, nonce),
    confirmation sans rien créer, puis compte créé : en attente, sans mot de passe, rôle membre, **adresse vérifiée
    d'office** (Gmail), aucun mail ;
  - Google, reconnexion : session ouverte sur le même compte, sans doublon ;
  - aucun avertissement ni erreur dans `storage/logs/laravel.log` pendant ces essais.
- **Préprod avec ses clés** (10 décembre 2026) : les quatre variables collées par l'utilisateur sur le service
  `kantica-back` ; Railway a relancé le dernier déploiement sans rien reconstruire (voir « Source des services et incident
  du 5 décembre 2026 »), `/version.txt` toujours égal au dernier commit de `develop` (`1bfdf33`) ;
  `GET /api/auth/providers` rend `{"data":["google","facebook"]}`, aussi à travers le proxy du front ;
  `POST /api/auth/google/redirect` et `/facebook/redirect` rendent l'adresse du fournisseur avec le bon `client_id` et
  l'adresse de retour de la préprod ; `GET /api/me/social-accounts` répond pour une session admin déjà ouverte (deux
  fournisseurs proposés, aucun lié).
- **Non vérifié** : **une vraie connexion ou liaison en préprod** (l'utilisateur a choisi de ne pas la faire le
  10 décembre 2026) : les deux secrets collés sur Railway n'y ont donc servi à aucun échange de code ; ce sont les lignes
  du `.env` local, éprouvées en local. Avec les vrais fournisseurs, restent non essayés : la liaison à un compte existant
  depuis l'écran de connexion (d'un appui ou par mot de passe), une identité déjà liée à un autre compte, un refus chez
  le fournisseur, une identité Facebook sans adresse (`rerequest`), la liaison de Facebook depuis « Comptes liés », un
  compte Google Workspace ou d'une autre adresse que Gmail, un téléphone. En préprod : une connexion par mot de passe
  réussie depuis la migration (une session admin déjà ouverte dans le navigateur de l'utilisateur y fonctionne) ; et,
  faute de SMTP (`MAIL_MAILER=log`), un compte créé par Facebook n'y reçoit pas son mail de vérification : son lien n'est
  que dans le journal du service, et sans lui le compte, une fois validé, reçoit le 403 `EMAIL_NOT_VERIFIED`
  (`EnsureAccountIsActive`), comme tout compte inscrit par mot de passe.

### Vocabulaire du répertoire (KAN-94, lot 5)

- Décidé par l'utilisateur le 1er décembre 2026 : dans les messages de l'API et à l'écran, **« chant »** et non « cantique »
  (un Kyrie ou un psaume n'est pas un cantique), **« strophe »** et non « section », **« Paroles »** pour l'ensemble des
  strophes, **« cote »** et non « référence » (code SECLI ou autre). Le code garde ses noms anglais (`Song`, `SongSection`,
  `reference`) et l'API ses routes et ses champs (`sections`, `reference`) : seuls les textes changent.
- Messages mis à jour : `SongRequest` (dont « Cette cote est déjà utilisée par un autre chant. », « Un chant doit avoir au
  moins une strophe. »), `AssignSongToMassPartRequest`, `SetMassPartSectionOrderRequest`, et les messages levés par les
  actions (`CreateSongAction`, `UpdateSongAction`, `SyncSongSectionsAction`, `SetMassPartSectionOrderAction`,
  `GenerateMassPptxAction` : « Aucun chant à projeter : … »). Les libellés des diapositives (« Couplet 2 », « Refrain »)
  ne changent pas.
- Chaque règle de `SongRequest` a désormais son message en français (titre, auteur, cote, notes, texte d'une strophe :
  « La cote ne peut pas dépasser 50 caractères. ») : sans lui, Laravel répondait en anglais avec le nom brut du champ
  (« The reference field must not be greater than 50 characters. », `APP_LOCALE=en`, revue de la PR).
- Les sections plus anciennes de ce fichier gardent l'ancien vocabulaire (cantique, section, référence) : même sens.
- **Vérifié** : tests qui comparent ces messages mis à jour (`CreateSongTest`, dont le message exact de chaque champ
  invalide, `SongSectionsTest`, `SongThemeTest`, `AssignSongToMassPartTest`, `SetMassPartSectionOrderTest`,
  `GenerateMassPptxTest`), suite complète sous SQLite (1241 réussis, 5 ignorés), `pint --test`.

### Répertoire (KAN-18)

- Liste du répertoire (US-04) : `ListSongsAction` (`GET /api/songs?search=&page=`, `ListSongsRequest`), 20 cantiques par
  page, triés par titre sans tenir compte de la casse ni des accents (« Ô filii » est rangé avec les O). Recherche, tri et
  pagination se faisaient en PHP sur tout le répertoire ; depuis KAN-101, en SQL sur un texte normalisé (voir « Recherche du
  répertoire »), avec le même résultat sous PostgreSQL et SQLite.
- `search` : titre ou auteur, sans casse ni accents, tous les mots doivent se retrouver ; 100 caractères au plus. La
  référence et les paroles ne sont pas cherchées (champ « Titre ou auteur » de la maquette). `page` est bornée à 100 000 :
  sans borne, `PHP_INT_MAX` passait la validation et le décalage de la page (`forPage`) finissait en erreur 500. Les
  listes des membres, des rôles et de l'historique des imports ont la même borne (voir « Rôles (KAN-35) »).
- Réponse : `SongListItemResource` (`id`, `title`, `author`, `reference` : ce que la liste affiche, comme
  `MemberListItemResource`), lue par `SongRepository::allForList()` (ces seules colonnes, sans tri SQL) ; le cantique complet
  reste servi par `SongResource`. `meta.total` suit la recherche, `meta.songs_count` (« 13 cantiques ») porte sur tout le
  répertoire. Recherche et tri passent par `Str::ascii` : « Cœur » se lit « coeur », « Æterna » « aeterna ».
- Accès : `SongPolicy::viewAny`, sur la route, ouvert aux trois rôles (membre, secrétaire, admin) ; un compte sans rôle
  reçoit un 403, un compte en attente le 403 `ACCOUNT_PENDING_VALIDATION` du middleware `account.active`.
- Droits des autres routes `/api/songs` (relevés par les revues de KAN-18) : chaque route contrôle le rôle elle-même
  avec la classe (`->can(..., Song::class)`), donc **403 avant tout 404**. `GET /{song}` : même droit que la liste
  (`viewAny`, `SongPolicy::view` aligné). `POST /`, `PUT /{song}` et `DELETE /{song}` : **admin seulement**
  (`create`, `update`, `delete` avec `RoleName::Admin` ; KAN-13 : « Un utilisateur non admin ne peut pas créer de
  cantique », modification « uniquement pour l'Admin »). Avant, un compte sans rôle pouvait lire chaque cantique, et tout
  compte validé pouvait en créer, modifier ou supprimer.
- Défense en profondeur : les FormRequests contrôlent aussi le rôle, après la route. `CreateSongRequest` et
  `DeleteSongRequest` appellent la Policy avec la classe (`SongPolicyTest` le vérifie hors des routes) ;
  `UpdateSongRequest` (KAN-38) charge le cantique de la route et l'appelle avec lui (couverte par
  `SaveSongAuthorizationTest`). `view`, `update` et `delete` prennent donc le cantique en option (`?Song $song = null`),
  aucun droit n'en dépendant encore ; `SongPolicyTest` vérifie que les deux appels donnent la même réponse.
- Les routes `/{song}` limitent l'identifiant à 18 chiffres (`where` sur le groupe `songs`, `[0-9]{1,18}`, sous
  `PHP_INT_MAX`) : un identifiant non numérique ou trop grand donne un 404 au lieu d'une erreur 500 sur le paramètre
  `int` du contrôleur (`whereNumber` laissait passer `99999999999999999999`). Cette contrainte remplace les
  `whereNumber` de KAN-38 (rebase de sa branche sur `develop`, 28 novembre 2026) ; elle garantit aussi l'identifiant
  que lit `UpdateSongRequest`.
- Suppression : `DeleteSongAction` reçoit l'identifiant, lit le cantique une seule fois (404 s'il n'existe pas, pour
  l'admin ; verrouillé depuis KAN-100, voir « Vidéo et partitions ») et le supprime par le modèle, pour que les événements Eloquent (et les sections de KAN-38) suivent ; une
  suppression directe par identifiant éviterait la lecture mais les court-circuiterait. Le rôle « responsable » que
  citait `SongPolicy` n'existe pas : règle effective inchangée.
  `AttachSongToMassRequest` et `SongController::attach` n'ont aucune route (code mort).
- Thèmes liturgiques (filtre `?theme=`, `themes` de chaque ligne) : voir « Thèmes liturgiques (KAN-23) ».
- `Song::uniqueIds()` renvoie `['uuid']` : sans lui, `HasUuids` écrivait l'UUID dans `id` (bigint) et toute création de
  cantique échouait sous PostgreSQL. Correction reprise à l'identique de la PR de KAN-38, pour une fusion sans conflit.
- Cantiques de démonstration : `php artisan db:seed --class=SongReferenceSeeder` (les 13 cantiques de la maquette, sans
  thème ni section : les paroles se saisissent en modifiant le cantique, KAN-13). Lancé à la main, jamais par `app:deploy` ; relancé, il ne
  crée que les titres absents et ne touche à aucun autre cantique. Requête Bruno `songs/list`.
- **Vérifié** : `ListSongsTest` (29 tests, dont « œ », un cantique sans auteur, le jeu de démonstration et la page trop
  grande), `DeleteSongTest` (10 tests, dont le 403 avant le 404, l'identifiant non numérique ou trop grand et une seule
  lecture du cantique), `ShowSongTest` (7 tests), `SaveSongAuthorizationTest` (10 tests : admin, autres rôles, sans rôle, invité,
  compte en attente), `SongPolicyTest` (appels avec et sans le cantique, contrôle des FormRequests), suite
  complète sous SQLite et sous PostgreSQL, appels réels sur la base de dev avec un compte membre (tri, recherche sans
  accents, compteur, 422, 401) et avec l'admin (suppressions 204, cantique inconnu 404, lecture d'un cantique 200).
  **Non vérifié** : la préprod Railway, où le jeu de démonstration n'a pas été chargé.

### Sections d'un cantique (KAN-38)

- Les sections (`SectionType` : `couplet`, `refrain`, `pont`) se saisissent avec le cantique : `sections: [{id?, type, number?, text}]`
  sur `POST /api/songs` et `PUT /api/songs/{song}`. `SyncSongSectionsAction` aligne les sections sur la liste (crée sans `id`,
  met à jour avec `id`, supprime les absentes), dans la transaction de `CreateSongAction` et `UpdateSongAction`. La position est
  le rang dans la liste ; le numéro (Couplet 1, 2, 3) est saisi, facultatif, jamais calculé à l'enregistrement (la fiche
  affiche `display_number`, calculé à la lecture : voir KAN-25). À la modification, `sections` absent
  ou `null` laisse les sections inchangées, `[]` les supprime toutes.
- Une section utilisée dans l'ordre d'une messe (`mass_song_sections`) ne peut pas être supprimée (422, rien n'est enregistré) :
  la cascade SQL la retirerait en silence de messes déjà préparées ou chantées. Choix à confirmer avec la présidente avant US-18.
  Les sections sont verrouillées avant ce contrôle et le cantique l'est à la modification (`findByIdForUpdate`), pour que deux
  modifications simultanées passent l'une après l'autre.
- Bornes : 100 sections par cantique, 5000 caractères par texte de section, 2000 pour `notes`.
- `GET /api/songs/{song}` ajoute `usage` : `ShowSongAction`, `SongUsageRepository` (jointures et tri en SQL, messes jusqu'à la
  date du jour comprise) et `SongDetailResource`. `times_sung` compte toutes les utilisations, `history` garde les 50 plus
  récentes. La liste, l'ajout et la modification ne renvoient pas `usage`.
- `Song` et `SongSection` ciblent la colonne `uuid` (`uniqueIds()`) : `HasUuids` visait sinon la clé `id`, entière. Huit autres
  modèles ont le même défaut (`Libretto`, `Prayer`, `UserPayment`, `SongLibretto`, `LinkType`, `MassPart`, `SongLink`,
  `SongTheme`), non corrigé ici (`SongTheme` l'a été par KAN-23, `MassPart` par KAN-21).

### Strophes : libellés, type « autre », refrains numérotés (KAN-97, lot 5)

- Trois types (`SectionType`) : `couplet`, `refrain`, `autre` (décision du 1er décembre 2026) ; une strophe « autre » porte un
  libellé saisi à la main (`song_sections.label`, 50 caractères : « Pont », « Coda », « Antienne »), obligatoire pour ce type
  et refusé pour les autres (`required_if`, `prohibited_unless` de `SongRequest`, messages en français). L'ancien type
  `pont` est refusé. **Migration** `2026_12_02_000001` : les ponts existants deviennent des « autre » libellés « Pont » (aucun
  texte perdu) ; `down()` rend les ponts (libellé « Pont », sans casse ni accents) et s'arrête avant tout
  changement, en les listant, s'il existe d'autres strophes « autre » (« Coda ») : l'ancien type n'a pas d'équivalent, et
  l'ancien code ne lirait pas une strophe « autre » (revue de la PR).
- **Numéro affiché** (`VerseNumbering`, étendu) : le numéro saisi l'emporte toujours, pour tous les types, et reste attaché à
  la strophe quand elle est déplacée ; sans lui, un couplet suit le couplet précédent, un refrain suit le refrain précédent
  **seulement quand le chant en a plusieurs** (un refrain unique n'a pas de numéro), une strophe « autre » n'en a pas.
- **Libellé affiché** (`App\Support\SectionLabels`) : « Couplet 2 », « Refrain » ou « Refrain 2 », « Pont » (« Pont 2 » avec un
  numéro saisi). Renvoyé par `SongResource` (`label` : le libellé saisi, relu par le formulaire ; `display_label` : le
  libellé affiché) et par les paroles publiques (`label`, `ShowPublicMassLyricsAction`) ; repris par le programme et le PPTX
  (« Entrée · Couplet 2 », « Entrée · Pont », `MassProgramBuilder`) et par le résumé de l'ordre de chant
  (`SectionOrderSummary` : « C2 », « R » ou « R1 », « R2 », et le libellé entier d'une strophe « autre », décision du cadrage).
- `GET /api/songs/section-labels` (`ListSectionLabelsAction`, `SongSectionRepository::otherLabels`, admin comme la saisie d'un
  chant) : `{data: ["Pont", "Coda"]}`, les libellés « autre » déjà utilisés, du plus fréquent au moins fréquent, 50 au plus,
  pour les suggestions du formulaire. Regroupés sans casse ni accents, en PHP (« Pont » et « pont » : une seule suggestion,
  sous l'orthographe la plus utilisée, usages additionnés ; revue de la PR).
- **Vérifié** : `SectionLabelsTest` (8 cas), `SectionLabelMigrationTest` (ponts convertis, retour arrière, arrêt sur une « Coda »),
  `VerseNumberingTest` (refrains unique, multiples, numérotés), `SectionOrderSummaryTest`, `SongSectionsTest` (type « autre »,
  libellé obligatoire ou refusé, ancien type refusé, refrains numérotés, numéro saisi conservé après un déplacement, route
  des libellés, regroupement sans casse ni accents et droits), `ShowSongTest`, `MassProgramTest`, `PublicMassTest` ; suite
  complète sous SQLite (1288 réussis, 6 ignorés, avant la revue), ces fichiers sous SQLite et PostgreSQL après la revue,
  `pint --test` ; migration jouée sur la base de dev.

### Ajout d'un cantique (KAN-13)

- Ajout (US-01) : `POST /api/songs` (`CreateSongAction`, `CreateSongRequest`), **admin seulement**. La route, la Policy et
  l'enregistrement viennent de KAN-38 et KAN-18 ; KAN-13 ajoute les deux règles ci-dessous (réponses du 29/11) et la couverture de
  tests des champs du cantique.
- Champs : `title` (obligatoire, 255 au plus), `author` (255), `reference` (50), `notes` (2000), `sections` (voir KAN-38). Chaîne
  vide lue comme absente (`null`), espaces autour des valeurs retirés. Auteur et référence restent facultatifs (point du ticket
  « obligatoires ou non » non tranché).
- **Référence unique** (« la référence fait foi »), à l'ajout comme à la modification : règle `unique` de `SongRequest` (le cantique
  modifié ignore sa propre ligne), 422 « Cette référence est déjà utilisée par un autre cantique. ». Comparaison exacte, après
  retrait des espaces : « 041 » et « 41 » sont deux références, « cff-001 » et « CFF-001 » aussi. Le titre n'est pas une clé, et
  plusieurs cantiques sans référence restent possibles. Filet : index unique `songs.reference` (migration `2026_11_29_000000`) ;
  une course entre deux enregistrements donne un 422 (`UniqueConstraintViolationException` convertie par `CreateSongAction` et
  `UpdateSongAction`), pas une erreur 500. Seule la violation de l'index de la référence est convertie
  (`SongRepository::isReferenceViolation()` : nom de l'index sous PostgreSQL, colonne `songs.reference` sous SQLite) ; une autre
  contrainte unique (uuid) est relancée telle quelle (revue de la PR #24).
- La migration **s'arrête** s'il existe déjà des références en double (elles sont listées dans le message) : choisir le cantique à
  supprimer est une décision métier. Tant qu'elles ne sont pas corrigées à la main, `app:deploy` échoue au démarrage. À vérifier
  avant de déployer : `SELECT reference, COUNT(*) FROM songs WHERE reference IS NOT NULL GROUP BY reference HAVING COUNT(*) > 1;`
- **Au moins une section** : `sections` obligatoire à l'ajout (absent, `null` ou `[]` : 422 « Un cantique doit avoir au moins une
  section. »). À la modification, `sections` absent ou `null` laisse les sections inchangées, mais `[]` est refusé (avant, il les
  supprimait toutes). Les cantiques enregistrés avant la règle, sans section (jeu de démonstration), restent modifiables sans
  renvoyer de liste. `SongRequest::sectionsPresenceRules()` porte la différence entre l'ajout et la modification.
- Thèmes liturgiques (champ de la maquette d'édition) : `theme_ids`, voir « Thèmes liturgiques (KAN-23) ».
- **Vérifié** : `CreateSongTest` (38 tests : champs, bornes, référence unique à l'ajout et à la modification, course convertie
  en 422, autre violation d'unicité relancée), `SongReferenceMigrationTest` (3 : doublons existants, NULL multiples, nom de
  l'index lu par `isReferenceViolation()`), `SongSectionsTest` (70) et `SaveSongAuthorizationTest` (10) mis à jour, suite
  `tests/Feature/Song` (182) et suite complète (861 réussis, 1 ignoré) sous SQLite, `pint --test` ; PostgreSQL (index unique, migration) par le job « Tests » de la CI.
  **Non vérifié** : appels réels sur le back de dev.

### Fiche d'un cantique (KAN-25)

- Fiche (US-05) : `GET /api/songs/{song}` (`ShowSongAction`, `SongDetailResource`), en place depuis KAN-38 et KAN-18 :
  le cantique et ses sections triées par position, chargées en une requête (`SongRepository::findWithSections`), lecture
  ouverte aux trois rôles (`viewAny`, compte validé), 403 avant tout 404. KAN-25 y ajoute deux champs.
- `sections[].display_number` : numéro de la pastille d'un couplet sur la fiche, calculé à la lecture par
  `App\Support\VerseNumbering` (aussi renvoyé par l'ajout et la modification, `SongResource`). Le numéro saisi (`number`,
  KAN-38) l'emporte ; sans lui, le couplet suit le précédent (1 pour le premier) : `[refrain, couplet, couplet]` donne
  `[null, 1, 2]`, `[couplet 3, couplet]` donne `[3, 4]`. Refrain et pont : `null`, même numérotés, sans interrompre la
  suite. `number` n'est jamais réécrit : le formulaire le relit tel quel. Le ticket demandait un numéro « calculé » ;
  le numéro saisi passe d'abord (cadrage validé le 30 novembre 2026). Le futur PPTX (lot 3) pourra reprendre ce calcul.
- `can.update` (`SongDetailResource` seulement) : `SongPolicy::update` appelée avec le cantique, vraie pour l'admin
  seulement. La fiche affiche ou masque son crayon ; la vraie barrière reste la Policy de `PUT /songs/{song}`. Sans
  compte connecté (ressource sérialisée hors d'une route protégée), `false` plutôt qu'une erreur 500 (revue de la PR).
- La borne de 999 ne vaut que pour la saisie (`number`) : un couplet sans numéro après le couplet 999 affiche 1000.
- Les sections sont renvoyées telles que saisies : un refrain saisi une fois n'est pas répété après chaque couplet
  (point du ticket tranché au cadrage, la maquette le répète).
- Les thèmes liturgiques (`themes`) sont renvoyés depuis KAN-23 (voir « Thèmes liturgiques (KAN-23) ») ; l'historique d'usage (`usage`, KAN-38) reste
  renvoyé mais la fiche ne l'affiche pas (aucune maquette, point ouvert du ticket).
- Requête Bruno `songs/show` : tests de `display_number` et de `can.update`, documentation.
- **Vérifié** : `ShowSongTest` (15 tests, dont sections créées dans le désordre, numéros de pastille saisis et calculés,
  cantique sans auteur, référence ni section, `can.update` pour les trois rôles et sans compte, 30 sections lues en une
  seule requête), `VerseNumberingTest` (8 cas, dont un numéro saisi plus petit que le précédent et la suite au-delà de
  999), suite complète sous SQLite (877 réussis, 1 ignoré), `tests/Feature/Song` et `tests/Unit/Support` sous
  PostgreSQL (222 réussis avant la revue, la CI les rejoue), `pint --test`. Appels réels sur le back de dev : PUT puis GET
  (`display_number` 1 et 2, puis 3 et 4 avec un premier couplet numéroté 3), `can.update` vrai pour l'admin et crayon
  absent pour un membre, 403 pour un compte sans rôle. Les quatre migrations en attente de la base de dev (KAN-38, KAN-12,
  KAN-13) y ont été jouées pour l'occasion. **Non vérifié** : la préprod Railway.

### Catégories de chants (KAN-95, lot 5)

- Les thèmes liturgiques de KAN-23 deviennent des **catégories**, chacune dans une **famille** (décision de l'utilisateur du
  1er décembre 2026) : `season` (**temps liturgique**, liste fixe : Avent, Noël, Carême, Pâques, Temps ordinaire), `ordinary`
  (**ordinaire de la liturgie**, administrable, créé avec Entrée, Kyrie, Gloria, Psaume, Acclamation, Credo, Prière
  universelle, Quête, Offertoire, Sanctus, Anamnèse, Pater noster, Paix, Agnus Dei, Communion, Action de grâce, Envoi) et
  `theme` (**thème**, administrable : Marial, Pentecôte…). Un chant peut avoir plusieurs catégories, dans plusieurs familles.
  Énumération `SongCategoryFamily` (`editable()` : ordinaire et thème).
- Modèle : `song_themes` devient `song_categories` (`SongCategory`), avec `family` et `code` (celui de `LiturgicalSeason`
  pour un temps : `advent`, `christmas`, `lent`, `easter`, `ordinary`, clé stable pour les suggestions de chants du lot 6 ;
  null sinon, index unique) ; le pivot `song_song_theme` devient `song_song_category` (`song_category_id`). Le nom n'est plus
  unique que **dans sa famille** (index unique `song_categories_family_name_unique`, contrôle sans casse ni accents dans la
  requête). Couleur : une par catégorie ; les temps ont leur couleur liturgique fixe (violet `#6b3fa0` pour l'Avent et le
  Carême, or `#c9a227` pour Noël et Pâques, vert `#2e7d4f` pour le Temps ordinaire), l'ordinaire de départ le Bleu CFF.
- **Migration** `2026_12_02_000000` (données conservées) : un thème nommé comme l'un des cinq temps ou comme un moment de
  l'ordinaire de départ (sans casse ni accents) passe dans cette famille, avec son identifiant et ses chants, sous le nom
  canonique ; plusieurs thèmes pour une même catégorie (« Noël » et « Noel ») se fondent dans le premier, liens des chants
  reportés sans doublon. Les catégories de départ absentes sont créées, les autres thèmes restent des thèmes. Rejouée, elle ne
  recrée rien. Son `down()` ne supprime rien : chaque catégorie, de toute famille (l'ordinaire ajouté ou reclassé par l'admin
  compris), redevient un thème avec ses chants (revue de la PR) ; il s'arrête avant tout changement, en les listant, si deux
  familles ont une catégorie du même nom (le nom redeviendrait unique dans toute la table). Rejouée après un `down()`, la
  migration reprend les thèmes de même nom ; une catégorie de l'ordinaire ajoutée par l'admin reste alors un thème. Sur la base de dev, « Carême » et « Temps ordinaire » étaient des thèmes (jeu de démonstration) : ils deviennent des
  temps, d'où la règle « tout thème nommé comme l'un des cinq temps » plutôt que les seuls Avent, Noël et Pâques du ticket.
- Ordre partout (`SongCategoryOrder`, expressions SQL valables sous PostgreSQL et SQLite) : temps dans l'ordre de l'année, puis
  ordinaire et thèmes dans l'ordre de leur création (l'ordinaire de départ suit l'ordre de la messe).
- Routes (`SongCategoryController`, `SongCategoryPolicy`, chaque route contrôle le rôle avec la classe : 403 avant tout 404,
  `{category}` limité à 18 chiffres) : `GET /api/song-categories` (trois rôles ; chaque catégorie avec `songs_count`),
  `POST`, `PUT /{category}` et `DELETE /{category}` (admin). `{name, color, family}` avec `family` dans `ordinary`, `theme` :
  un temps ne se crée pas (422 sur `family`), ne se modifie pas (422 sur `category`, « Un temps liturgique ne se modifie
  pas. ») et ne se supprime pas (« … ne se supprime pas. »). Changer `family` reclasse la catégorie avec ses chants. La
  suppression (décision du cadrage) retire la catégorie de ses chants ; l'écran annonce d'abord `songs_count`.
  `UpdateSongCategoryRequest` et `DeleteSongCategoryRequest` lisent la catégorie avant la validation (404 même avec des champs
  invalides). Modification et suppression verrouillent la catégorie (`findByIdForUpdate`, dans une transaction) avant de la
  relire : l'une passe avant l'autre (revue de la PR). Une course sur le nom (index unique) donne un 422, pas une erreur 500.
- Chant : `category_ids` sur `POST` et `PUT /api/songs` (20 au plus, distincts, existants, identifiants de 18 chiffres au plus
  comme ceux des routes, sinon `exists` donnerait une erreur 500 sous PostgreSQL ; absent d'un `PUT` : inchangées,
  `null` ou `[]` : aucune) ; réponses `categories: [{id, name, color, family, code}]` (liste, fiche, ajout, modification,
  composition d'une messe). Filtre `GET /api/songs?category={id}` (18 chiffres au plus ; remplacé par les filtres multiples de
  KAN-102). **Retirés**
  : `/api/liturgical-themes`, `theme_ids`, `themes`, `?theme=` (les PR back et front sont fusionnées l'une après l'autre).
- Course entre une suppression et l'enregistrement d'un chant : `SongRepository::setCategories` verrouille en lecture
  (`FOR SHARE`) les catégories qu'il pose, `DeleteSongCategoryAction` verrouille la catégorie (`FOR UPDATE`) avant de la lire :
  l'un passe avant l'autre. Une catégorie supprimée entre la validation et ce verrou donne un 422 sur `category_ids` (« Une
  catégorie choisie vient d'être supprimée : rechargez le chant. ») et rien n'est enregistré, plutôt qu'une clé étrangère
  vers une ligne disparue (erreur 500) ou un chant enregistré sans elle à l'insu du client (revue de la PR).
- Requêtes Bruno `songs/song-categories`, `-create`, `-update`, `-delete` (après `list`), et `create`, `update`, `list`.
- **Vérifié** : `SongCategoriesTest` (ordre par famille, `songs_count`, droits, ajout, temps refusé à l'ajout, à la
  modification et à la suppression, reclassement, nom unique dans la famille sans casse ni accents, même nom dans une autre
  famille, suppression, champs invalides, 404, course convertie en 422, catégorie supprimée avant l'enregistrement refusée,
  verrous sous PostgreSQL), `SongCategoryTest` (catégories d'un chant : plusieurs familles et leur ordre, remplacement, retrait,
  inchangées sans `category_ids`, filtre, une seule requête, jeu de démonstration), `SongCategoriesMigrationTest` (conversion
  avec chants conservés, fusion de « Noël » et « Noel », thème « communion » repris par l'ordinaire, retour arrière sans
  perte puis migration rejouée, arrêt sur un nom partagé par deux familles, et les deux tests de la migration des couleurs de
  KAN-23, rejoués après le `down()` de celle-ci), suite complète sous SQLite (1257 réussis, 6 ignorés), `tests/Feature/Song` sous PostgreSQL.

### Préférences d'un compte (KAN-103, lot 5)

- **Modèle** : `users.preferences` (JSON, nullable, migration `2026_12_02_000007`), cast `array` ; NULL tant que rien n'est
  enregistré. `App\Support\UserPreferences::withDefaults` complète les valeurs rangées : `song_list_columns` (informations
  de la liste du répertoire, énumération `SongListColumn` : `author`, `categories`, `mass_setting`, `reference`, `last_sung` ;
  **auteur et catégories par défaut**, décision du cadrage), `theme` (`light`, `dark`, ou null tant que l'écran n'a pas
  enregistré celui du navigateur), `lyrics_size` (cran de -3 à 4 de la taille des paroles, ou null de même) et, depuis
  KAN-121, `attendance_view` (vue de la saisie des présences d'un événement qui prend des inscriptions : `subscribers` ou
  `choir`, null tant qu'aucune n'a été choisie). Propres à chaque personne (décision du cadrage) ; elles ne règlent que la
  liste, la fiche montre tout. Une valeur rangée invalide (écriture
  hors de l'application, colonne retirée depuis) revient à sa valeur par défaut, sans erreur (revue de la PR).
- **Routes** (groupe `account.active`, le compte du jeton, aucun identifiant dans l'adresse) : `GET /api/me/preferences`
  (`ShowPreferencesAction`) et `PATCH /api/me/preferences` (`UpdatePreferencesAction`, `UpdatePreferencesRequest`) : seules
  les clés envoyées changent, et seules les clés choisies sont rangées (une valeur par défaut n'est pas figée en base, revue
  de la PR) ; une clé inconnue est refusée (422 « Cette préférence n'existe pas. ») ; colonnes connues et
  distinctes, thème clair ou sombre, taille de -3 à 4 (rangée en entier même envoyée en chaîne, revue de la PR), messages
  en français. Le compte est verrouillé avant d'être relu
  (`UserRepository::preferencesForUpdate`, `FOR UPDATE`) : deux enregistrements simultanés (le thème depuis la barre
  latérale, la liste depuis « Préférences ») passent l'un après l'autre. Réponse : `UserPreferencesResource`.
- **Liste du répertoire** : chaque ligne porte `last_sung_at` (« 2026-11-29 » ou null), la date de la messe la plus récente,
  jusqu'au jour de la chorale compris, où le chant a été chanté : sous-requête de `SongRepository::pageForList`, comparée au
  lendemain (sous SQLite, la date est rangée avec une heure). La messe chantée y était déjà (`mass_setting`, KAN-99). Toujours
  renvoyée, que la colonne soit choisie ou non : le front affiche ce que la personne a choisi (une liste qui dépendrait du
  choix devrait le porter dans son adresse et son cache), et la sous-requête ne coûte qu'une requête pour la page (pas dans
  le comptage de la pagination), sur l'index de `mass_songs.song_id` (migration `2026_12_02_000008` : PostgreSQL n'en crée
  pas pour une clé étrangère, revue de la PR). PostgreSQL ne l'évalue que pour les lignes de la page, après le tri et la
  limite (plan relevé par `EXPLAIN ANALYZE` sur la base de dev : `SubPlan` en 20 boucles pour 37 chants).
- **Vérifié** : `PreferencesTest` (valeurs par défaut, enregistrement clé par clé, chacun les siennes, huit saisies
  invalides dont une clé inconnue, thème et taille remis à null, invité et compte en attente, verrou sous PostgreSQL),
  `SongLastSungTest` (dernière messe jusqu'au jour compris, messe à venir ignorée, requêtes constantes), `ListSongsTest`
  (format d'une ligne) ; suite complète sous SQLite (1515 réussis, 11 ignorés) et sous PostgreSQL (1526 réussis), ces fichiers sous PostgreSQL, `pint --test` ;
  migration jouée sur la base de dev.

### Filtres du répertoire (KAN-102, lot 5)

- `GET /api/songs` reçoit, en plus de la recherche (KAN-101), du livret (`libretto`, KAN-96) et de la messe chantée
  (`mass_setting`, KAN-99) :
  - `categories[]` : plusieurs catégories, 20 au plus, distinctes et existantes (identifiants de 18 chiffres au plus) ;
    **« ou » dans une famille, « et » entre familles** (décision du cadrage) : Noël et Avent donnent les chants de l'un ou de
    l'autre, Noël et Entrée les chants qui ont les deux. Une condition `EXISTS` par famille, sur le pivot
    `song_song_category`, aucune requête sans catégorie choisie. L'existence est vérifiée en une requête
    (`SongCategoryRepository::countExisting`), et non une par identifiant ; une catégorie supprimée entre la validation et la
    lecture vide la liste plutôt que de laisser passer tout le répertoire (revue de la PR). L'ancien `category` (un seul
    identifiant, KAN-95) reste lu et s'ajoute à la liste, 20 au plus en tout : un écran d'avant KAN-102 encore en cache
    continue de filtrer ;
  - `with_score` (« Avec partition ») : au moins une partition visible, une partition masquée ne compte pas ;
  - `with_video` (« Avec vidéo ») : au moins un lien YouTube (type « YouTube » de `link_types`), un autre lien ne compte pas.
  Booléens `0` ou `1` (règle `boolean`). Tous les filtres se cumulent entre eux et avec la recherche. Messages en français
  (« On ne peut pas filtrer sur plus de 20 catégories. », « Une catégorie choisie n'existe pas. », « Une catégorie est
  choisie deux fois. »…).
- `ListSongsDTO` porte `categoryIds`, `withScore`, `withVideo` ; `SongRepository::pageForList` reçoit le DTO.
- **Vérifié** : `SongFiltersTest` (16 tests : catégories d'une famille et de familles différentes, ancien paramètre, avec
  partition visible ou masquée, avec lien YouTube ou autre, cumul avec la recherche et le livret, huit filtres invalides
  dont 20 catégories plus l'ancien paramètre, catégorie supprimée entre-temps, nombre de requêtes constant) ; `tests/Feature/Song` sous SQLite et PostgreSQL, `pint --test`.

### Recherche du répertoire (KAN-101, lot 5)

- **En SQL** (`SongRepository::pageForList`), filtres, tri et pagination compris : le répertoire n'est plus chargé en mémoire.
  Chaque chant porte son texte de recherche **normalisé** (minuscules, sans accents : `SongSearchText::normalize`,
  `Str::ascii`), en cinq colonnes de `songs` (migration `2026_12_02_000006`, qui ne fait que les créer, sans dépendre du code
  de l'application : `app:deploy` les remplit ensuite, revue de la PR) :
  `search_title` (aussi la clé de tri), `search_aliases`, `search_details` (auteur, cote), `search_related` (noms des
  catégories et des livrets, messe chantée et compositeur), `search_lyrics` (texte des strophes) ; les valeurs d'une colonne
  sont séparées par un retour à la ligne. Les mots cherchés sont normalisés de la même façon et comparés par `LIKE` : même
  résultat sous PostgreSQL et SQLite, sans l'extension `unaccent`. « % » et « _ » sont cherchés tels quels (échappés par
  « ! », déclaré dans chaque `LIKE` : les deux bases n'ont pas le même échappement par défaut). Titre trié octet par octet
  (`collate "C"` sous PostgreSQL, qui trierait sinon selon la langue de la base ; SQLite le fait déjà).
- **Règles** (décisions du cadrage) : tous les mots, chacun dans le titre, un nom usuel, l'auteur, la cote, une catégorie, un
  livret, la messe chantée (nom ou compositeur) ou les paroles ; un mot de 1 à 4 chiffres trouve aussi la **page exacte**
  (« 41 » et non 141, dans le livret choisi, sinon dans tous ; règle de KAN-96, étendue à chaque mot). **Rang**
  (`search_rank`) : 1 quand le titre, les noms usuels ou la page suffisent à tous les mots, 2 avec les autres informations,
  3 quand il faut les paroles. Tri : rang, page dans le livret choisi, titre, identifiant. 100 caractères au plus (inchangé),
  dont seuls les **10 premiers mots distincts** comptent (revue de la PR : chacun est cherché dans cinq colonnes). Une
  recherche dont il ne reste aucun mot une fois normalisée (émojis, signes retirés par la translittération) ne trouve rien,
  plutôt que tout le répertoire. Chaque `LIKE '%mot%'` parcourt toute la table, sans index : acceptable pour le répertoire
  d'une chorale (quelques centaines de chants) ; au-delà de quelques milliers, passer à une recherche plein texte.
- **Réponse** (`SongListItemResource`) : `match` (null sans recherche) : `found_in`, les champs où les mots ont été trouvés
  (`title`, `alias`, `page`, `author`, `reference`, `category`, `libretto`, `mass_setting`, `lyrics`, dans cet ordre : pour
  chaque mot, le premier groupe qui le contient), et `excerpt`, l'extrait des paroles quand il a fallu les chercher : la ligne
  de la première strophe qui contient le mot, réduite à 12 mots autour de lui, « … » aux coupures, accents gardés. Calculés
  en PHP pour les 20 lignes de la page ; les strophes ne sont lues (une requête) que pour les lignes de rang 3.
  `matched_alias` (KAN-98) est inchangé. Le choix d'un chant dans une messe passe par la même route.
- **Tenu à jour** : titre, noms usuels, auteur et cote à chaque enregistrement du modèle, d'où qu'il vienne
  (`SongSearchObserver`, `saving` ; une colonne n'est recalculée que si ce dont elle dépend change, ou à la création, et a été
  lu : un chant chargé en partie puis enregistré garde son texte, revue de la PR) ; strophes et ce que le chant cite par `SongRepository::refreshSearch`, appelé par
  `CreateSongAction` et `UpdateSongAction` (dans leur transaction) et par le renommage ou la suppression d'une catégorie,
  d'un livret ou d'une messe chantée (pour ses chants, **après** la transaction : ces actions verrouillent la catégorie puis
  écriraient les chants, quand l'enregistrement d'un chant les verrouille dans l'ordre inverse). `refreshSearch` verrouille
  les chants (par identifiant croissant) avant de les relire : un chant enregistré au même moment passe avant ou après, et son
  texte n'est jamais écrasé par un calcul fait sur ses anciennes strophes (revue de la PR). Écrit sans passer par le modèle
  (ni événement ni `updated_at`), par lots de 200 chants, chacun dans sa transaction. Après un renommage ou une suppression
  déjà validés, un échec n'est pas renvoyé à l'admin (l'opération a réussi) : il est journalisé
  (`refreshSearchAfterCommit`) et se rattrape par la commande (revue de la PR). Les colonnes valent NULL tant que le texte n'a
  pas été calculé : `app:deploy` remplit ces seuls chants (colonnes créées par la migration, chant écrit hors de
  l'application), sans tout recalculer ni verrouiller à chaque démarrage du conteneur ; un texte calculé vide (titre fait
  d'émojis) n'est pas repris (étape « Texte de recherche des chants », `RefreshSongSearchAction`, revue de la PR). Le recalcul complet passe par `php artisan app:refresh-song-search` (après une écriture faite hors de l'application
  sur les strophes ou les relations) ; `SongReferenceSeeder` l'appelle après avoir posé ses catégories.
- **Vérifié** : `SongSearchTest` (21 tests : chaque champ et son `found_in`, majuscules et accents, mots répartis, ordre
  titre, nom usuel, auteur, paroles, extrait et ses coupures, page exacte, « % » et « _ », texte suivi après la modification
  du chant et le renommage puis la suppression d'une catégorie, d'un livret et d'une messe chantée, commande, colonnes
  vides après la migration puis remplies par `app:deploy` (les seuls chants sans texte ; la commande, tous ; un titre fait
  d'émojis n'est pas repris), échec de la mise à jour après une suppression journalisé sans erreur, 10 mots
  distincts au plus, recherche d'émojis seuls sans résultat, chant chargé en partie qui garde son texte, verrou des chants
  sous PostgreSQL, nombre de requêtes constant), `ListSongsTest` mis à jour (la cote est cherchée, `match` dans une
  ligne) ; `tests/Feature/Song` sous SQLite et PostgreSQL (471 réussis) ; migration jouée sur la base de dev, recherches
  réelles (paroles « venite » avec son extrait, auteur, cote, catégorie).

### Vidéo et partitions (KAN-100, lot 5)

- **Liens** (`song_links` et `link_types` du MCD) : `links: [{url}]` sur `POST` et `PUT /api/songs` (`SongRequest` : liste,
  10 au plus, adresses **https** de 2000 caractères au plus, `url:https`, sans doublon ; absents d'un `PUT` : inchangés ;
  `null` ou `[]` : aucun). Le **type est déduit de l'adresse** (décision du cadrage, `SongLinkKind::fromUrl` : youtube.com,
  youtu.be, youtube-nocookie.com et leurs sous-domaines donnent `youtube`, le reste `autre`) ; la migration
  `2026_12_02_000005` crée les lignes « YouTube » et « Autre » de `link_types`, dont le nom devient unique (elle s'arrête en les
  listant s'il existe des doublons). `SongRepository::setLinks` remplace la liste, les deux types lus une seule fois.
  Réponses : `links: [{id, url, type}]` (fiche, ajout, modification).
- **Partitions** (`song_scores`, `SongScore` : nom d'origine, chemin, type, taille, `is_masked` faux par défaut, déposant) :
  - `POST /api/songs/{song}/scores` (multipart `file`, admin) : **PDF, JPEG ou PNG de 10 Mo au plus** (décision du cadrage),
    type reconnu **sur le contenu** (`mimes` passe par finfo : un texte renommé en `.pdf` est refusé). Rangée sur le disque des
    partitions (`kantica.scores.disk`, `KANTICA_SCORES_DISK`, `local` par défaut : sa racine `storage/app/private` est sur le
    volume durable de la préprod ; `s3` plus tard), sous `scores/{uuid du chant}/` et un nom aléatoire
    (`SongScoreRepository::storeFile`, seul à écrire sur ce disque avec `deleteFiles`), **avant** la transaction : son
    écriture (10 Mo, vers S3 plus tard) ne tient pas le verrou du chant (revue de la PR). La ligne est créée chant
    verrouillé ; si elle n'est pas écrite (chant supprimé entre-temps, erreur), le fichier rangé est retiré. Le nom affiché est celui du fichier choisi, nettoyé
    (`StoreSongScoreRequest::scoreName`, revue de la PR) : blancs changés en espaces, caractères de contrôle et de mise en
    forme invisibles retirés (un U+202E inverserait l'affichage, « fdp.exe » se lisant « exe.pdf »), espaces réduits, 255
    caractères au plus, « partition.pdf » s'il n'en reste rien ; guillemets et accents restent (Symfony les échappe dans
    `Content-Disposition`, avec un nom ASCII de repli).
  - `PATCH /api/songs/{song}/scores/{score}` (`{is_masked}`, admin) ; `DELETE …` (admin) : la ligne, puis le fichier une fois
    le retrait validé (`DB::afterCommit`, même dans une transaction englobante : annulée, la partition revient avec son
    fichier). Dépôt, masquage et retrait verrouillent le chant (revue de la PR). Une partition d'un autre chant donne un 404.
  - **Supprimer un chant retire ses fichiers** (`DeleteSongAction`) : dans une transaction, le chant est verrouillé
    (`findByIdForUpdate`, comme par un dépôt : un dépôt simultané passe avant, son fichier part avec les autres, ou après, et
    reçoit un 404), ses partitions partent par la clé étrangère en cascade, leurs fichiers une fois la suppression validée
    (`DB::afterCommit`, revue de la PR). Un fichier qui ne part pas (disque indisponible) ne bloque rien mais est journalisé
    (`SongScoreRepository::deleteFiles`, avertissement « Partitions : fichiers non supprimés du disque. »).
  - **Ouverture** : `GET /api/scores/{score}/file`, **hors du groupe authentifié** (un nouvel onglet n'envoie pas le jeton) :
    adresse **signée, relative et de courte durée** (`SongScoreUrl`, `signed:relative`, `KANTICA_SCORES_URL_MINUTES`, 120 par
    défaut ; relative pour rester valable derrière le proxy du front), `throttle:60,1`, fichier servi `inline` sous son nom
    d'origine, `Cache-Control: private, no-store` (une partition masquée ou retirée ne reste pas en cache) et
    `X-Content-Type-Options: nosniff` (le navigateur s'en tient au type relevé au dépôt). La réponse est
    construite par `SongScoreRepository::response`, appelé par `OpenSongScoreAction`. Une partition **masquée** ne s'ouvre
    que par une adresse émise pour l'admin (`admin=1`, couvert par la signature) ; sinon, comme un fichier disparu du disque,
    404. Comme toute adresse signée, celle de l'admin ouvre le fichier à qui la détient (copiée, gardée dans un historique) :
    elle n'est posée que sur les partitions masquées et ne vaut que **10 minutes** (`KANTICA_SCORES_ADMIN_URL_MINUTES`, revue
    de la PR) ; une partition visible reçoit l'adresse ordinaire, même pour l'admin.
  - **Erreurs de l'onglet** (`ScoreFileErrorResponse`, rendu d'exception déclaré dans `bootstrap/app.php`, pour cette seule
    route) : un texte simple en français au lieu de la page d'erreur anglaise de Laravel. 403 (lien expiré ou altéré) :
    « Ce lien de partition a expiré ou n'est pas valide : rechargez la page du chant dans Kantica, puis rouvrez la
    partition. » ; 404 : « Cette partition n'est plus disponible : elle a été retirée ou masquée. » ; 429 : « Trop de
    partitions ouvertes en une minute : réessayez dans un instant. » (avec `Retry-After`).
  - Réponses : `scores: [{id, name, mime, size, is_masked, url}]` sur la fiche, ajout et modification, **toutes pour l'admin,
    sans les masquées pour les autres rôles** ; rien sur le programme public (décision du cadrage).
- **Répertoire** : chaque ligne porte `first_link` (`{url, type}` ou `null`, bouton « Écouter ») et `first_score` (`{id, name,
  url}` ou `null`, bouton « Partition », jamais une partition masquée, même pour l'admin) ; lus en deux requêtes pour toute la
  liste.
- `LinkType` et `SongLink` déclarent `uniqueIds()` (`HasUuids` visait la clé `id`, défaut relevé par KAN-38).
- nginx du back : `client_max_body_size 40m` et PHP 40 Mo suffisent ; le front monte sa limite à 12 Mo (PR front). Le nginx
  local (`docker/nginx/nginx.conf`) n'avait pas de limite, donc 1 Mo par défaut (413 sur une partition de 2 Mo, constaté à
  l'écran, et sur un import Excel de plus de 1 Mo) : 40 Mo comme la préprod, `docker exec kantica-back-nginx nginx -s reload`
  pour le prendre en compte.
- Requêtes Bruno `songs/scores-upload` (fichier `songs/partition.pdf` de la collection), `scores-mask`, `scores-delete` ;
  `create`, `update`, `show`, `list` documentées.
- **Vérifié** : `SongLinksTest` (ajout, gardés sans la clé, remplacés, retirés, huit saisies invalides dont `http`,
  `javascript:` et le doublon, type déduit de huit adresses, fiche et `first_link`), `SongScoresTest` (dépôt d'un PDF, images
  PNG et JPEG réelles, quatre fichiers refusés dont un texte nommé `.pdf` et un exécutable, 10 Mo acceptés, droits avec 403
  avant 404, 404 d'une partition d'un autre chant, masquage, retrait avec le fichier, chant supprimé avec ses fichiers,
  partitions masquées cachées aux membres, ouverture par l'adresse signée sans jeton, adresse absente, altérée ou expirée
  refusée, partition masquée ouverte par la seule adresse de l'admin, fichier disparu, limite de 60 ouvertures,
  `first_score` ; après la seconde revue : adresse de l'admin réservée aux partitions masquées et refusée après 10 minutes,
  erreurs de l'onglet en français, fichiers gardés quand la suppression d'un chant ou d'une partition est annulée et retirés
  seulement à la validation d'une transaction englobante, ces deux tests échouant sur l'ancien code ; après la troisième :
  en-tête `nosniff`, échec de suppression journalisé ; après la quatrième : nom nettoyé, guillemets et accents portés par
  l'en-tête de l'onglet ; après la cinquième : fichier retiré quand la ligne n'est pas écrite), `DeleteSongTest`
  (verrou du chant sous PostgreSQL) ; suite complète sous SQLite (1447 réussis, 8 ignorés, avant la seconde revue),
  `tests/Feature/Song`, `tests/Feature/Mass` et les livrets sous PostgreSQL (653 réussis), ces fichiers sous SQLite et
  PostgreSQL après la seconde revue, `pint --test` ; migration jouée sur la base de dev. **Non vérifié** : le disque de
  la préprod (volume Railway) et un fichier réel de 10 Mo à travers les deux nginx.

### Messes chantées (KAN-99, lot 5)

- **Modèle** : `mass_settings` (`MassSetting` : `name` unique, 100 caractères, `composer` facultatif, 255) et
  `songs.mass_setting_id` (migration `2026_12_02_000004`, clé étrangère `nullOnDelete`). Un chant appartient à **une seule**
  messe chantée (décision du cadrage) ; « messe chantée » s'écrit toujours en deux mots.
- **Routes** (`MassSettingController`, `MassSettingPolicy` ; chaque route contrôle le rôle avec la classe, 403 avant tout
  404 ; `{massSetting}` limité à 18 chiffres) : `GET /api/mass-settings` (trois rôles : par nom sans casse ni accents, tri en
  PHP, chacune avec `songs_count` et `songs: [{id, title}]` par titre, deux requêtes), `GET /{massSetting}` (avec ses chants),
  `POST`, `PUT /{massSetting}` et `DELETE /{massSetting}` (admin, `{name, composer}`). Nom unique sans casse ni accents
  (`MassSettingRepository::isNameTaken`, index `mass_settings_name_unique` en filet, course convertie en 422 « Cette messe
  chantée existe déjà. »). `UpdateMassSettingRequest` et `DeleteMassSettingRequest` lisent la messe chantée avant la
  validation (404). Modification et suppression la verrouillent. **Supprimer** une messe chantée laisse ses chants au
  répertoire, sans groupe (décision du cadrage).
- **Chant** : `mass_setting_id` sur `POST` et `PUT /api/songs` (existante, 18 chiffres au plus ; absent d'un `PUT` :
  inchangée, `null` : aucune). `SongRepository::lockMassSetting` la verrouille en lecture (`FOR SHARE`) avant l'écriture :
  supprimée entre la validation et ce verrou, 422 sur `mass_setting_id` (« La messe chantée choisie vient d'être supprimée :
  rechargez le chant. »). Réponses : `mass_setting: {id, name, composer}` ou `null` (`SongResource`, liste) ; la fiche y
  ajoute `songs` (tous les chants du groupe, par titre : le front retire celui de la fiche). `GET /api/songs?mass_setting=`
  ne garde que ses chants (422 si elle est inconnue). « Appliquer une messe chantée » à une messe : lot 6.
- Requêtes Bruno `songs/mass-settings`, `-create`, `-update`, `-delete` ; `create`, `update`, `show`, `list` documentées.
- **Vérifié** : `MassSettingsTest` (ordre par nom et chants, fiche, trois rôles, sans rôle, en attente, invité, ajout et
  modification, suppression qui garde les chants, nom unique sans casse ni accents, six champs invalides, droits avec 403
  avant 404, 404, course convertie en 422, autre violation relancée, messe chantée supprimée avant l'enregistrement, verrous
  sous PostgreSQL), `SongMassSettingTest` (ajout, gardée sans la clé, remplacée, retirée par `null`, quatre valeurs
  invalides, fiche avec les chants du groupe, `null` sans messe chantée, liste et filtre), `ListSongsTest` ; suite complète
  sous SQLite (1407 réussis, 8 ignorés), `tests/Feature/Song`, `tests/Feature/Mass` et les livrets sous PostgreSQL (613
  réussis, verrous compris), `pint --test` ; migration jouée sur la base de dev.

### Noms usuels (KAN-98, lot 5)

- **Modèle** : `songs.aliases` (JSON, migration `2026_12_02_000003` : liste vide pour les chants existants), cast `array`,
  liste vide par défaut à la création (`$attributes`) ; une valeur nulle (ligne écrite hors du modèle) se lit comme une liste
  vide.
- **Saisie** : `aliases` sur `POST` et `PUT /api/songs` (`SongRequest`) : 10 au plus (décision du cadrage), 255 caractères
  chacun, ni vide (une chaîne d'espaces devient `null`, refusée) ni en double sans tenir compte de la casse ni des accents
  (règle `distinctAliasRule`, sur la seconde occurrence : « Ce nom usuel est déjà dans la liste. »). Espaces autour retirés.
  Absent d'un `PUT` : inchangés ; `null` ou `[]` : aucun. Renvoyés par `SongResource` (`aliases`, dans l'ordre de saisie).
- **Recherche** (`ListSongsAction`) : tous les mots dans le titre, l'auteur ou les noms usuels, sans casse ni accents ; le choix
  d'un chant dans une messe passe par la même route. Chaque ligne porte `matched_alias` (`SongListItemResource`) : le nom
  usuel qui a fait trouver le chant (décision du cadrage : la liste l'affiche sous le titre), `null` quand le titre et
  l'auteur contiennent déjà tous les mots, ou sans recherche. Seuls comptent les mots absents du titre et de l'auteur (revue
  de la PR) : le premier nom usuel qui les contient tous, à défaut le premier qui en contient un ; les mots peuvent ainsi se
  répartir entre l'auteur et un nom usuel (« adam minuit »). `aliases` doit être une liste JSON (règle `list`).
- Requêtes Bruno `songs/create` (`aliases` envoyés et testés), `update`, `show`, `list` documentées.
- **Vérifié** : `SongAliasesTest` (ajout, remplacement, gardés sans la clé, retirés par `[]` ou `null`, liste vide par défaut et
  valeur nulle, huit saisies invalides dont le doublon sans casse ni accents, dix acceptés, recherche par nom usuel et
  `matched_alias`, rien quand le titre ou l'auteur suffisent, mots répartis, nom usuel sans rapport ou déjà couvert par le
  titre, objet JSON refusé), `ListSongsTest` (format d'une ligne) ; suite complète sous SQLite (1371 réussis avant la revue),
  `tests/Feature/Song` et `tests/Feature/Mass` sous PostgreSQL.

### Livrets (KAN-96, lot 5)

- **Livrets** (`libretti`, `Libretto`) : un nom **unique** (50 caractères, sans tenir compte de la casse ni des accents :
  `LibrettoRepository::isNameTaken`, index unique `libretti_name_unique` en filet, course convertie en 422) et **une couleur**,
  celle de la couverture (`#rrggbb`, rangée en minuscules ; décision du cadrage : une seule, au lieu des deux colonnes du MCD).
  Ordre partout : celui de la création (`orderBy('id')`) ; sans livret choisi, le répertoire montre la page du premier.
- **Pages** (`song_libretti`, `SongLibretto`) : une ligne par chant et par livret (index unique `(song_id, libretto_id)`), page
  de **1 à 9999** ; plusieurs chants peuvent partager une page (décision du cadrage). `position` ne sert plus.
- **Migration** `2026_12_02_000002` : `color` reprend la première couleur du MCD quand elle est au format `#rrggbb` (Bleu CFF
  sinon), `color_one` et `color_two` sont retirées, le nom devient unique ; `song_libretti` est recréée avec `page`. Elle
  s'arrête avant tout changement, en les listant, s'il existe des chants rangés dans un livret (sans page à reprendre) ou des
  livrets de même nom ; aucune route n'écrivait ces tables avant ce ticket. Son `down()` s'arrête s'il existe des pages.
- **Modèles** : `Libretto` et `SongLibretto` déclarent leur table (`libretti`, `song_libretti` : Eloquent déduirait
  `librettos`) et `uniqueIds()` (`HasUuids` visait la clé `id`, défaut relevé par KAN-38). `Song::libretti()` porte la page
  (`withPivot('page')`), dans l'ordre des livrets.
- **Routes** (`LibrettoController`, `LibrettoPolicy` ; chaque route contrôle le rôle avec la classe : 403 avant tout 404 ;
  `{libretto}` limité à 18 chiffres) : `GET /api/libretti` (trois rôles, avec `songs_count`), `POST`, `PUT /{libretto}` et
  `DELETE /{libretto}` (admin, `{name, color}`). `UpdateLibrettoRequest` et `DeleteLibrettoRequest` lisent le livret avant la
  validation (404 même avec des champs invalides). Modification et suppression verrouillent le livret (`findByIdForUpdate`).
  **Supprimer un livret** retire les pages de ses chants (clé étrangère en cascade), les chants restent (décision du cadrage).
- **Chant** : `libretti: [{libretto_id, page}]` sur `POST` et `PUT /api/songs` (`SongRequest` : livret existant, une fois par
  chant, 20 au plus, identifiant de 18 chiffres au plus ; page entière de 1 à 9999 ; messages en français). Absent d'un `PUT` :
  pages inchangées ; `null` ou `[]` : aucune. `SongRepository::setLibretti` remplace les pages par le modèle `SongLibretto`
  (qui pose l'UUID), après avoir verrouillé en lecture (`FOR SHARE`) les livrets posés : un livret supprimé entre la
  validation et ce verrou donne un 422 sur `libretti` (« Un livret choisi vient d'être supprimé : rechargez le chant. ») et rien
  n'est enregistré. Réponses (liste, fiche, ajout, modification) : `libretti: [{id, name, color, page}]` (`LibrettoResource`,
  `page` lue sur le pivot).
- **Répertoire** (`ListSongsAction`) : `?libretto={id}` (422 s'il est inconnu) ne garde que les chants de ce livret, **triés par
  page**, puis par titre sur une même page ; il se cumule avec `?category=` et la recherche. **Un nombre seul** dans la recherche
  (« 41 ») trouve aussi les chants de cette page, exactement (41 et non 141 ni 4, décision du cadrage) : dans le livret choisi,
  sinon dans n'importe quel livret ; les titres qui contiennent ce nombre restent trouvés. Les livrets de tous les chants sont
  lus en une requête (`allForList`).
- Requêtes Bruno `songs/libretti`, `libretti-create`, `libretti-update`, `libretti-delete` ; `create`, `update`, `show` et
  `list` documentent `libretti`. Au passage, `update` et `show` n'utilisent plus le type `pont` (retiré par KAN-97) ni les
  `themes` (retirés par KAN-95).
- **Vérifié** : `LibrettiTest` (ordre et `songs_count`, trois rôles, sans rôle, en attente, invité, ajout, modification avec
  pages gardées, suppression qui garde les chants, nom unique sans casse ni accents, huit champs invalides, droits avec 403 avant
  404, 404 avant validation, course convertie en 422, autre violation relancée, livret supprimé avant l'enregistrement, verrous
  sous PostgreSQL), `SongLibrettiTest` (ajout, remplacement, pages gardées sans la clé et retirées par `[]` ou `null`, page
  partagée, douze saisies invalides, lignes de la liste, livret choisi trié par page, cumul avec la catégorie et la recherche,
  filtre invalide, nombre seul exact, nombre dans le livret choisi, fiche, chant supprimé, requêtes constantes),
  `LibrettiMigrationTest` (couleur reprise ou par défaut, arrêts sur des chants sans page et des noms en double, unicité en
  base, retour arrière et son arrêt) ; suite complète sous SQLite (1355 réussis, 7 ignorés), `tests/Feature/Song`,
  `tests/Feature/Mass` et les livrets sous PostgreSQL (560 réussis), `pint --test` ; migration jouée sur la base de dev.

### Thèmes liturgiques (KAN-23) — remplacés par les catégories (KAN-95)

- Thèmes **administrables** par l'admin (décision de l'utilisateur au cadrage, 30 novembre 2026, qui remplace la liste fixe
  d'abord prévue) : ajout et modification, **pas de suppression** (un thème peut être rattaché à des cantiques). **Plusieurs
  thèmes par cantique** (la maquette n'en montre qu'un), rangés dans la table de liaison `song_song_theme` du MCD.
- Modèle : `song_themes` (MCD) gagne `color` (migration `2026_11_30_000000`), couleur **libre** choisie par l'admin, au format
  `#rrggbb`, rangée en minuscules ; défaut `#5f6675` (Ardoise) pour une ligne déjà présente hors des thèmes de départ. Le nom
  est unique : index unique `song_themes.name` et contrôle **sans tenir compte de la casse ni des accents** dans la requête
  (« noël », « Noel » ou un tréma combiné sont refusés si « Noël » existe ; comparaison en PHP par `Str::ascii`, comme la
  recherche du répertoire, `LOWER()` de SQLite ignorant les accents). Comme pour la référence (KAN-13), la
  migration **s'arrête** et liste les noms en double s'il en existe déjà. `SongTheme::uniqueIds()` ajouté : sans lui,
  `HasUuids` écrivait l'UUID dans `id` et toute création de thème échouait sous PostgreSQL.
- Thèmes de départ, créés **une seule fois** par la migration (pas par `app:deploy`, qui recréerait un thème renommé) :
  Avent `#6b3fa0`, Noël et Pâques `#c9a227`, Pentecôte `#9e1b1b`, Marial `#6a8fd0`, couleurs relevées sur la maquette du
  répertoire. Rejouée sur des thèmes existants, elle leur pose ces couleurs sans créer de doublon.
- Routes (`LiturgicalThemeController`, `SongThemePolicy`, chaque route contrôle le rôle avec la classe : 403 avant tout 404) :
  `GET /api/liturgical-themes` (trois rôles, ordre de création : ceux de départ dans l'ordre de l'année liturgique),
  `POST /api/liturgical-themes` et `PUT /api/liturgical-themes/{theme}` (admin, `{name, color}`, 201 ou 200). `{theme}` limité
  à 18 chiffres. `UpdateLiturgicalThemeRequest` lit le thème avant la validation : un thème inconnu donne un 404 même avec des
  champs invalides. Une course sur le nom (index unique) donne un 422, pas une erreur 500
  (`SongThemeRepository::isNameViolation()`, même principe que la référence).
- Cantique : `theme_ids` sur `POST` et `PUT /api/songs` (liste d'identifiants existants, distincts, 20 au plus). `null` ou
  `[]` : aucun thème. **Absent d'un `PUT`, les thèmes restent inchangés**, comme les sections (revue de la PR : un client qui
  ne connaît pas les thèmes, par exemple un front d'avant KAN-23 encore en cache, les effaçait en modifiant le titre ; c'est
  arrivé sur la base de dev pendant le développement). Réponses (liste, fiche, ajout,
  modification) : `themes: [{id, name, color}]`, dans l'ordre de la liste des thèmes (relation `Song::themes` triée).
- Filtre du répertoire `GET /api/songs?theme={id}` : les cantiques qui ont ce thème, même parmi d'autres ; il se cumule avec la
  recherche, `meta.total` le suit, `meta.songs_count` compte tout le répertoire. Thème inconnu : 422. La liste lit les thèmes
  de tous les cantiques en une seule requête (`allForList`).
- `SongReferenceSeeder` pose le thème de la maquette sur ses 13 cantiques qui n'en ont aucun (un thème renommé depuis n'est plus
  trouvé : le cantique reste sans thème).
- Requêtes Bruno `songs/liturgical-themes`, `liturgical-themes-create`, `liturgical-themes-update`, et `create`, `update`,
  `show`, `list` mises à jour.
- Courses : deux admins qui créent « Noël » et « noël » au même instant passeraient tous deux (l'index exact ne voit pas la
  casse), et deux modifications simultanées d'un thème se remplacent (la dernière gagne). Laissé tel quel : un seul admin
  gère les thèmes en pratique, rien n'est perdu et un thème se renomme ; un index sur `LOWER(name)` ne vaudrait que sous
  PostgreSQL.
- **Vérifié** : `LiturgicalThemesTest` (34 tests : thèmes de départ et leurs couleurs, droits des trois rôles, d'un compte sans
  rôle, invité et compte en attente, ajout, modification, nom unique sans casse, champs invalides dont une couleur avec du CSS,
  404 avant validation, course convertie en 422, autre violation relancée, migration avec doublons ou thèmes existants),
  `SongThemeTest` (23 tests : plusieurs thèmes, remplacement, retrait par liste vide ou `null`, thèmes gardés sans
  `theme_ids`, thème inconnu, doublon,
  bornes, droits, liste et fiche, thème renommé, filtre seul et avec la recherche, liens de pagination, une seule requête,
  jeu de démonstration), suite complète sous SQLite (932 réussis, 1 ignoré), `tests/Feature/Song`, `tests/Feature/Console` et
  `tests/Unit` sous PostgreSQL (418 réussis), `pint --test`. Appels réels sur le back de dev (migration jouée, puis écrans du
  front) : liste, ajout (« noël » refusé), modification d'une couleur, thèmes d'un cantique, filtre. **Non vérifié** : la
  préprod Railway.

### Messes (KAN-21)

- Liste et création des messes (US-16) : `ListMassesAction` (`GET /api/masses?period=upcoming|past&page=`), `CreateMassAction`
  (`POST /api/masses`), `UpdateMassAction` (`PUT /api/masses/{mass}`) et `DeleteMassAction` (`DELETE /api/masses/{mass}`).
  Requêtes `CreateMassRequest` et `UpdateMassRequest` (règles communes dans `MassRequest`), `ListMassesRequest` (trait
  `ValidatesPage`) et `DeleteMassRequest` ; DTO `MassDTO` (création et modification) et `ListMassesDTO`.
- Champs : `date` (`AAAA-MM-JJ`, entre 2000 et 2100), `liturgical_name` (255 au plus) et `prayer_cycle` (`LiturgicalCycle` :
  `A`, `B`, `C`), tous obligatoires. `notes` et `is_public` ne se saisissent pas (aucun écran) : valeur par défaut de la base à
  la création (`is_public` faux depuis KAN-11, qui en fait l'indicateur du partage, et plus lu depuis KAN-110 : le statut du
  programme le remplace, brouillon à la création), inchangés à la modification. Plusieurs messes le même jour sont permises (veillée et messe du jour, décision du
  cadrage). Le back ne calcule jamais le cycle : le front le propose d'après la date.
- Parties : à la création, une partie vide par type de partie, dans l'ordre de `mass_part_types.position`. La migration
  `2026_11_30_000001` ajoute cette colonne et crée les sept types de la maquette de composition (Entrée, Kyrie, Offertoire,
  Sanctus, Agnus Dei, Communion, Envoi ; KAN-7 n'en relevait que six, Communion figure vide sur la maquette web) ; un type déjà
  en base hors de cette liste passe après l'Envoi. Le nom d'un type est unique (index) : comme pour la référence (KAN-13), la
  migration **s'arrête** et liste les noms en double s'il en existe (revue de la PR). `Mass::parts()` est triée par identifiant
  (ordre de création) ; si KAN-7 rend la liste des parties personnalisable, il faudra une position propre à chaque partie.
  `MassPart::uniqueIds()` ajouté : sans lui, la création des parties échouait (même défaut que `Song`).
- Temps liturgique : `liturgical_season` de `MassResource` (`advent`, `christmas`, `lent`, `easter`, `ordinary`), **calculé
  d'après la date** par `App\Support\LiturgicalCalendar` (décision du cadrage, 30 novembre 2026 : ni champ ni colonne). Avent du
  premier dimanche de l'Avent (dimanche entre le 27 novembre et le 3 décembre) au 24 décembre ; Noël du 25 décembre au Baptême
  du Seigneur (Épiphanie le dimanche entre le 2 et le 8 janvier, comme en France et à Madagascar ; Baptême le dimanche suivant,
  ou le lundi quand l'Épiphanie tombe le 7 ou le 8) ; Carême du mercredi des Cendres au samedi saint ; temps pascal de Pâques
  (calcul grégorien) à la Pentecôte ; Temps ordinaire sinon. « Fête » (Toussaint, Christ Roi sur les maquettes) n'existe pas :
  ces messes prennent le temps de leur date.
- Liste : « À venir » à partir du jour même dans le fuseau de la chorale (`ChoirTime::today()`), de la plus proche à la plus
  lointaine ; « Passées » de la plus récente à la plus ancienne ; le même jour, ordre de création (inverse une fois passées).
  20 par page ; `period` vaut `upcoming` par défaut, une autre valeur donne 422. Chaque ligne porte `parts_count` et
  `ready_parts_count` (parties qui ont au moins un cantique : colonne « Chants » du web), comptés en sous-requêtes : le nombre
  de requêtes ne dépend pas du nombre de messes. Comparaison directe sur `date` (un index resterait utilisable) : sous SQLite,
  la date rangée avec une heure (« 2026-11-29 00:00:00 ») se compare au jour comme il faut.
- Droits (`MassPolicy`, qui remplace une Policy qu'aucune route n'appelait et qui citait le rôle « responsable ») : lecture,
  création et modification pour les trois rôles, compte validé ; chaque route contrôle le rôle avec la classe (403 avant tout
  404). La modification est ouverte à tout membre, même pour la messe d'un autre : choix validé au cadrage, comme la
  composition (KAN-7, « tout membre connecté et validé ») ; seule la suppression est restreinte. Suppression : **le créateur de la messe ou l'admin** (décision du cadrage), grâce à `masses.created_by` (migration
  `2026_11_30_000002`, `nullOnDelete`), posé par `CreateMassAction`. Une messe sans créateur (créée avant, ou compte supprimé)
  ne se supprime que par l'admin. La route de suppression ne contrôle que le rôle (`viewAny`) ; `DeleteMassRequest` lit la
  messe (404) puis appelle `MassPolicy::delete` avec elle. `UpdateMassRequest` lit aussi la messe avant la validation (404
  même avec des champs invalides).
- Les autres routes `/api/masses` (`GET /{mass}`, `GET /{mass}/program`, `GET /{mass}/pptx`, et la composition de KAN-7) contrôlent aussi le rôle
  (`view` ou `update`, trois rôles). `{mass}` et `{part}` sont limités à 18 chiffres, comme `{song}`.
- Suppression : `DeleteMassAction` supprime la messe par le modèle ; parties, cantiques, ordres de sections et rôles partent
  par les cascades de la base. Modification et suppression n'ont pas d'écran (aucune maquette).
- Requêtes Bruno `masses/list`, `create`, `update` et `delete`.
- **Vérifié** : `CreateMassTest` (25 tests : trois rôles, sept parties vides dans l'ordre, deux messes le même jour, cycle gardé
  tel que saisi, notes et visibilité ignorées, 14 champs invalides, sans rôle, compte en attente, invité), `ListMassesTest`
  (14 : tri des deux onglets, jour du fuseau de la chorale à la seconde, même jour, temps et parties prêtes, pagination,
  requêtes constantes, période inconnue, droits), `UpdateMassTest` (8), `DeleteMassTest` (11 : créateur, autre membre,
  secrétaire, admin, messe sans créateur, compte du créateur supprimé, créateur sans rôle, cascades, 404, 403 avant 404),
  `MassPartTypesMigrationTest` (4, dont l'arrêt sur des noms en double), `LiturgicalCalendarTest` (31 dates, dont les bornes de chaque temps sur plusieurs années),
  `ListPageTest` (six routes) ; suite complète sous SQLite (1026 réussis, 1 ignoré), messes, répertoire et tests unitaires sous
  PostgreSQL (506 réussis), `pint --test`. Appels réels sur le back de dev (migrations jouées) : création depuis l'écran du
  front (201, sept parties), liste des deux onglets, temps et cycle, parties prêtes, 422 d'une date hors bornes ; les messes de
  démonstration ont ensuite été supprimées par le modèle (parties et cantiques partis avec elles). **Non vérifié** : `PUT` et
  `DELETE` hors des tests (aucun écran), la préprod Railway.

### Composition d'une messe (KAN-7, KAN-17)

- Les deux tickets sont livrés ensemble, à la demande de l'utilisateur (cadrage du 30 novembre 2026) : ils partagent l'écran de
  composition. Routes, toutes ouvertes aux trois rôles (`MassPolicy::update` ou `view`, sur la route avec la classe : 403 avant
  tout 404), et chaque réponse est la messe composée (`MassResource` avec ses parties) :
  - `GET /api/masses/{mass}` : la messe composée (`ShowMassAction`, `MassRepository::findWithComposition`, nombre de requêtes
    constant) ;
  - `PUT /api/masses/{mass}/parts/{part}/song` (`{ song_id }`, `AssignSongToMassPartAction`) : associe ou remplace le cantique ;
  - `DELETE /api/masses/{mass}/parts/{part}/song` (`RemoveSongFromMassPartAction`) : retire le cantique (sans cantique, rien ne
    change) ;
  - `PUT /api/masses/{mass}/parts/{part}/sections` (`{ items: [{section_id, selected}] }`, `SetMassPartSectionOrderAction`) :
    l'ordre de chant, liste complète.
  Une partie d'une autre messe donne un 404 (`findPartOfMassForUpdate`). L'ancienne route `POST /{mass}/parts/{part}/songs`
  (plusieurs cantiques par partie, sans ordre) et le code mort `AttachSongToMass*` (aucune route, relevé par KAN-18) sont
  supprimés.
- **Un seul cantique par partie** (décision du cadrage) : index unique `mass_songs.mass_part_id` (migration `2026_11_30_000004`,
  qui s'arrête et liste les parties concernées s'il en existe avec plusieurs cantiques) ; `MassPart::massSong()` (`HasOne`).
  Changer de cantique supprime l'ancien avec son ordre (cascade) ; choisir de nouveau le même ne change rien, pour ne pas perdre
  un ordre réglé.
- **Ordre de chant** (`mass_song_sections`, MCD) : une ligne par élément, `position` (rang dans la liste) et `selected` (coché,
  chanté ; colonne ajoutée par la migration `2026_11_30_000003`, vraie par défaut). Une même section peut revenir plusieurs fois
  (refrain répété). Ordre par défaut à l'association : **celui du répertoire**, chaque section une fois, toutes cochées (décision
  du cadrage ; le front propose « Refrain entre les couplets » pour répéter le refrain). `PUT …/sections` remplace la liste dans
  une transaction : chaque section doit appartenir au cantique de la partie, et chacune doit figurer au moins une fois, cochée ou
  non (422 sinon, clé `items`) ; une partie sans cantique donne 422 ; 200 éléments au plus. `song_id` et `items.*.section_id`
  sont bornés à 18 chiffres, comme les identifiants des routes : au-delà, `exists` comparait la valeur à une colonne `bigint`,
  d'où une erreur 500 sous PostgreSQL (revue de la PR). Le cantique du répertoire n'est jamais
  modifié. Chaque écriture de la composition verrouille la partie (`findPartOfMassForUpdate`), puis le cantique lu
  (`SongRepository::findWithSectionsForUpdate`, le même verrou que sa modification) : une modification simultanée du cantique
  passe avant ou après, jamais entre la lecture des sections et l'écriture de l'ordre (revue de la PR : une section supprimée
  entre-temps aurait donné une erreur 500 sur la clé étrangère). Une section ajoutée au répertoire après la composition n'est
  pas dans l'ordre enregistré : la liste suivante doit la contenir (le front l'ajoute, décochée).
- **Résumé** (`MassPartResource::summary`, `App\Support\SectionOrderSummary`) : les sections cochées, dans l'ordre, « R » pour un
  refrain, « C2 » pour un couplet (numéro de la pastille de la fiche, `VerseNumbering`), « P » pour un pont, séparés par « · » ;
  « Texte complet » pour un cantique d'une seule section (Kyrie, Sanctus grégoriens de la maquette) ; vide si rien n'est coché ;
  `null` pour une partie vide. Prévu pour être repris par la prévisualisation (US-20) et le PPTX (US-19).
- `MassPartResource` : `id`, `type` (`{id, name}`), `song` (`SongResource`, avec ses sections dans l'ordre du répertoire et ses
  thèmes, ou `null`), `order` (`[{section_id, selected}]`, liste vide pour une partie vide) et `summary`. Une partie est « prête »
  dès qu'elle a un cantique (décision du cadrage, comme `ready_parts_count` de la liste).
- Conséquence de la règle de KAN-38 : une section utilisée dans l'ordre d'une messe ne peut plus être supprimée du cantique (422).
  Elle devient effective avec la composition ; choix toujours à confirmer avec la présidente.
- Requêtes Bruno `masses/show`, `assign-song`, `section-order` et `remove-song`.
- Le programme (KAN-5) et le PPTX (KAN-19) lisent la composition : voir « Programme et PPTX d'une messe (KAN-5, KAN-19) ».
- **Vérifié** : `ShowMassTest` (8 tests, dont la composition complète et le nombre de requêtes constant), `AssignSongToMassPartTest`
  (16, dont `PHP_INT_MAX` : association, remplacement, même cantique gardant son ordre, cantique sans section, validations, partie d'une autre messe,
  droits), `RemoveSongFromMassPartTest` (4), `SetMassPartSectionOrderTest` (20, dont une section ajoutée après la composition et le verrou sous PostgreSQL : refrain répété et couplet décoché, section d'un
  autre cantique, section manquante, partie sans cantique, validations, droits), `MassCompositionMigrationTest` (3),
  `SectionOrderSummaryTest` (9) ; suite complète sous SQLite (1087 réussis, 2 ignorés : les verrous propres à PostgreSQL) et sous
  PostgreSQL (1089), `pint --test`.
  Appels réels sur le back de dev (migrations jouées, cantiques de démonstration munis de sections le temps de la vérification,
  puis remis en état) : association depuis l'écran, ordre réglé, refrain entre les couplets, retrait, « Texte complet ». **Non
  vérifié** : la préprod Railway.

### Duplication d'une messe (KAN-24)

- `POST /api/masses/{mass}/duplicate` (`DuplicateMassAction`, `DuplicateMassRequest`, route `->can('create', Mass::class)`) :
  une nouvelle messe, avec `date`, `liturgical_name` et `prayer_cycle` (mêmes règles et messages que la création, `MassRequest`),
  reçoit une copie de chaque partie de la source (même type, même ordre, prière et antienne), de son cantique et de son ordre
  de chant, cases comprises, avec de nouveaux identifiants (`MassRepository::copyPart`). 201, la copie et ses parties (comme une
  création). Ouvert aux trois rôles, comme la création ; la copie appartient à qui duplique (`created_by` : lui et l'admin
  peuvent la supprimer). Notes et visibilité ne sont pas recopiées (valeurs par défaut de la base).
- La source n'est jamais modifiée, et la copie en est indépendante (changer l'une ne touche pas l'autre). `DuplicateMassRequest`
  lit la source avant la validation : une messe inconnue donne un 404, même avec des champs invalides ; le 403 d'un compte sans
  rôle passe avant (route).
- Dans une transaction, la messe source puis ses parties sont verrouillées avant la lecture (`findByIdForUpdate`,
  `findPartsForCopy`) : une composition de la source (qui verrouille la partie) ou sa suppression passent avant ou après la
  copie, jamais pendant. Les cantiques des parties sont ensuite verrouillés en lecture (`FOR SHARE`), puis cantiques et ordres
  relus : la suppression d'un cantique par l'admin attend la fin de la copie au lieu de la faire échouer sur une clé étrangère
  (erreur 500, revue de la PR) ; un cantique supprimé juste avant laisse sa partie vide dans la copie. Les sections recopiées
  sont utilisées par la source : la règle de KAN-38 empêche de les supprimer.
- Valeurs proposées par l'écran (décision du cadrage, côté front) : le dimanche après la messe source (le prochain dimanche si
  cette date est passée), le nom de la source, le cycle d'après la date. Le back ne calcule rien : il enregistre ce qu'il reçoit.
- Requête Bruno `masses/duplicate` (après `pptx` ; `remove-song`, `update` et `delete` passent en 9, 10 et 11).
- **Vérifié** : `DuplicateMassTest` (20 tests : copie de la composition de la maquette, cantique supprimé avant la copie, nouveaux identifiants, résumé relu par la
  composition de la copie, propriétaire, indépendance dans les deux sens, source inchangée, messe vide, sept champs invalides,
  source inconnue avant la validation, trois rôles, sans rôle, compte en attente, invité, verrous sous PostgreSQL) sous SQLite et
  PostgreSQL, `pint --test`.

### Programme public d'une messe (KAN-11)

> **Depuis KAN-110** (voir « Statuts du programme ») : le partage est remplacé par le statut du programme. `is_public` n'est
> plus lu, `POST` et `DELETE /api/masses/{mass}/publish` sont retirés, et la lecture publique par le jeton refuse un
> brouillon. Le reste de cette section décrit KAN-11 tel qu'il a été livré.

- Décisions du cadrage (30 novembre 2026) : le programme d'une messe se partage par un **lien public, ouvert sans connexion**
  (fidèles) ; **tout membre validé** peut partager, comme il compose la messe ; les paroles publiques sont les **sections cochées
  dans l'ordre de la messe**.
- Modèle : `masses.is_public` (MCD) devient l'indicateur du partage, **faux par défaut** ; colonne `masses.share_token` (32
  caractères, unique, nullable, **hors MCD**, validée par l'utilisateur au cadrage). La migration `2026_11_30_000005` passe toutes
  les messes existantes en privé : aucune n'avait de lien, et rien ne lisait `is_public` (vrai par défaut jusque-là). Le jeton
  n'est pas remplissable en masse (`$fillable`) : seul `MassRepository::share` le pose (`Str::random(32)`, générateur
  cryptographique) ; ni la création, ni la modification, ni la duplication (KAN-24 : copie privée, sans jeton) ne le reprennent.
- `POST /api/masses/{mass}/publish` (`PublishMassAction`) : la messe devient publique, son jeton est créé s'il n'existe pas
  (même lien à chaque partage) ; `DELETE` (`UnpublishMassAction`, sans écran) : privée, jeton effacé, l'ancien lien donne un 404,
  un nouveau partage en crée un autre. Messe verrouillée (`findByIdForUpdate`) : deux partages simultanés donnent le même jeton.
  `MassPolicy::update` sur la route (trois rôles, 403 avant tout 404) ; réponse `MassShareResource` (`id`, `is_public`,
  `share_token`). Le programme des membres (`GET /api/masses/{mass}/program`) porte aussi `share_token` (ou `null`) : l'écran
  partage alors le lien sans requête, ce qu'exige le partage natif d'iOS.
- Lecture publique, **sans connexion**, `throttle:60,1` (60 appels par minute et par adresse, 429 au-delà), `{token}` limité à 32
  caractères alphanumériques (autre forme : 404) :
  - `GET /api/public/masses/{token}` (`ShowPublicMassAction`, `PublicMassResource`) : date, nom liturgique, cycle, temps, puis
    les parties que le PPTX projette (`MassProgramBuilder` : une partie sans cantique ou sans section cochée n'y est pas,
    comme la Communion vide de la maquette), chacune `{id, name, title}`. Rien d'autre : ni identifiant de la messe, ni créateur,
    ni donnée des membres. La messe n'est lue qu'une fois, par son jeton, avec sa composition (revue de la PR : une seconde
    lecture par identifiant doublait le coût et pouvait renvoyer une messe dépubliée entre-temps) ;
  - `GET /api/public/masses/{token}/parts/{part}` (`ShowPublicMassLyricsAction`, `PublicMassLyricsResource`) : `part`, `song`
    (`title`, `author`) et `sections` (`type`, `number` : numéro de la pastille de la fiche, `text`) dans l'ordre de chant de la
    messe, refrain répété compris ;
  - messe privée, partage arrêté, jeton inconnu, partie d'une autre messe ou partie non montrée : le même 404, sans dire si la
    messe existe (`findPublicByToken`). **Depuis KAN-105**, un brouillon répond 404 avec le code `MASS_NOT_PUBLISHED` : la page
    publique dit « pas encore publié » plutôt que « introuvable ». Cela révèle qu'un brouillon existe à cet UUID, choix assumé :
    l'UUID ne se devine pas, et seul qui a reçu l'adresse le voit (voir « Adresses des messes »).
- Requêtes Bruno `masses/publish` (range `shareToken`), `masses/unpublish`, `public/mass` et `public/mass-lyrics` (dossier `public`,
  sans authentification) ; `remove-song`, `update` et `delete` passent en 11, 12 et 13.
- Arrêter le partage est ouvert à tout membre, même pour la messe d'un autre (décision du cadrage « tout membre », comme la
  composition) ; seule la suppression de la messe reste au créateur et à l'admin. Un test le fixe (revue de la PR).
- **Vérifié** : `PublishMassTest` (18 tests : messe privée à la création, jeton de 32 caractères, même lien au second partage,
  partage arrêté puis nouveau lien, arrêt par un autre membre, un lien par messe, jeton jamais repris d'une saisie, copie privée, programme portant le jeton,
  trois rôles, 404, 403 avant 404, compte en attente, invité, verrou sous PostgreSQL, migration et unicité), `PublicMassTest`
  (7 : programme sans connexion et parties montrées, paroles dans l'ordre de la messe, parties cachées ou étrangères, messe privée
  et jetons inconnus ou mal formés, partage arrêté, compte connecté, limite de 60 appels, une seule lecture de la messe), `CreateMassTest` et `UpdateMassTest`
  (visibilité par défaut fausse, jamais saisie) ; suite complète sous SQLite et PostgreSQL, `pint --test`. Sur la base de dev
  (migration jouée) : partage depuis l'écran du front, programme public et paroles sans connexion, jeton inconnu.
  **Non vérifié** : la préprod Railway.

### Statuts du programme (KAN-110, lot 6)

- Statut du programme d'une messe (décisions du cadrage du lot 6, 2 décembre 2026) : **Brouillon, Prêt, Terminé**
  (`App\Enums\MassStatus` : `draft`, `ready`, `done`). Seuls `draft` et `ready` sont rangés (`masses.status`, migration
  `2026_12_02_000009`, `draft` par défaut) : « Terminé » se calcule à la lecture, sans tâche planifiée
  (`MassStatus::effective`, `Mass::effectiveStatus`) : un programme prêt est terminé le lendemain de la messe, à l'heure de la
  chorale (`ChoirTime::today`) ; un brouillon reste un brouillon, même une fois la date passée.
- Une nouvelle messe et une copie (KAN-24) sont des brouillons. `PUT /api/masses/{mass}/status` (`SetMassStatusAction`,
  `UpdateMassStatusRequest`) avec `{status: "draft" | "ready"}` : « Terminé » ne se choisit pas (422, message en français).
  Ouvert à toute personne qui peut modifier la messe (`MassPolicy::update` sur la route, trois rôles, 403 avant tout 404 ; la
  messe est lue avant la validation : 404 même avec un statut invalide). La messe est verrouillée (`findByIdForUpdate`).
- Le statut **remplace le partage** de KAN-11 : `POST` et `DELETE /api/masses/{mass}/publish` sont retirés (avec
  `PublishMassAction` et `UnpublishMassAction`), `is_public` n'est plus lu ni écrit (colonne gardée, retirée de `$fillable`).
  Un programme prêt a toujours un lien : `MassRepository::setStatus` crée le jeton s'il n'existe pas et le garde d'un statut à
  l'autre ; repassé en brouillon, le lien ne mène plus nulle part (404). La lecture publique par le jeton
  (`findPublicByToken`) exigeait un statut rangé `ready` (donc prêt ou terminé). **Depuis KAN-105** (voir « Adresses des
  messes ») : le programme public se lit par l'UUID de la messe, `setStatus` ne crée plus de jeton, et ni `MassStatusResource`
  (ancien `MassShareResource`) ni le programme ne renvoient `share_token`.
- Réponses : `status` (statut affiché) dans `MassResource` (liste, fiche, création, modification, duplication) et dans le
  programme (`MassProgramResource`, avec `share_token`, `null` pour un brouillon) ; `MassShareResource` (`id`, `status`,
  `share_token`) pour le changement de statut. `is_public` a disparu des réponses.
- Messes existantes (migration) : passées, prêtes (donc terminées) ; à venir et partagées (`is_public` et un jeton), prêtes ;
  les autres, brouillons. Une messe rangée prête sans jeton en reçoit un, pour que « Partager » ait une adresse à copier.
- Requête Bruno `masses/status` (remplace `publish` et `unpublish`, range `shareToken`).
- **Vérifié** : `MassStatusTest` (nouvelle messe en brouillon, « Prête » avec un lien, retour en brouillon puis même lien,
  « Terminé » le lendemain à minuit à Antananarivo sans rien écrire, brouillon passé resté brouillon, statut dans la liste et
  le programme, cinq statuts invalides dont « done », messe inconnue avant la validation, trois rôles sur la messe d'un autre,
  sans rôle, en attente, invité, statut jamais repris de la modification, copie en brouillon, verrou sous PostgreSQL,
  migration des messes existantes), `PublicMassTest`, `CreateMassTest` et `UpdateMassTest` mis à jour ; `tests/Feature/Mass`
  sous SQLite ; `pint --test` ; migration jouée sur la base de dev.

### Adresses des messes (KAN-105, lot 6)

- Décisions de l'utilisateur (1er décembre 2026) et du cadrage du lot 6 (2 décembre 2026) : une messe est désignée par un
  **UUID** dans toutes les adresses, du front comme de l'API (son numéro se devine en comptant) ; un chant garde son numéro.
  `/masses/{uuid}` (front) est la page de lecture du programme, ouverte sans connexion ; un brouillon n'y montre rien.
- **Modèle** : colonne `masses.uuid` (migration `2026_12_02_000010` : chaque messe existante en reçoit un, `Str::uuid()`,
  puis la colonne devient obligatoire et unique). `Mass` utilise `HasUuids` avec `uniqueIds()` = `['uuid']` : une nouvelle
  messe, ou une copie (KAN-24), reçoit le sien à la création (UUID v7 de Laravel) ; `id` reste la clé interne et les clés
  étrangères. **Une insertion hors du modèle** (`DB::table('masses')->insert`, tests compris) doit fournir `uuid`.
- **Routes `/api/masses/{mass}`** : `{mass}` est l'UUID (contrainte de forme sur le groupe : 404 pour toute autre forme, le
  numéro compris ; majuscules acceptées, comparées en minuscules). `Route::bind('mass', …)` (`AppServiceProvider`) le traduit
  en identifiant avant le contrôleur, par `MassRepository::idForUuid` ; contrôleurs, requêtes et actions travaillent
  toujours sur l'identifiant, sans changement. La traduction ne lève jamais d'erreur : un UUID inconnu donne 0, que les
  actions refusent ensuite (404). Une valeur qui n'est pas un UUID donne 0 sans requête (sous PostgreSQL, la comparaison avec
  la colonne `uuid` finirait en erreur 500). **Le `Route::bind` vaut pour toute route qui nomme un paramètre `{mass}`** : une
  nouvelle route doit garder la contrainte de forme du groupe, et son action lire la messe (`findOrFail`), sinon elle
  travaillerait sur 0 au lieu de répondre 404 (revue de la PR). `SubstituteBindings` passe avant le `can` de la route (ordre de priorité de Laravel) : ne
  pas lever de 404 dans cette traduction, sinon un compte sans rôle saurait si la messe existe (403 avant tout 404, testé).
  Une requête de plus par appel (index unique).
- **Réponses** : `uuid` dans `MassResource` (liste, fiche, création, modification, duplication), dans le programme
  (`MassProgramResource`, qui ne renvoie plus `share_token`) et dans `MassStatusResource` (`id`, `uuid`, `status` ; ancien
  `MassShareResource`, sans `share_token`).
- **Lecture sans connexion** (`PublicMassController`, `throttle:60,1`) : `GET /api/public/masses/{uuid}` et
  `/{uuid}/parts/{part}` (programme et paroles de KAN-11, mêmes réponses : rien sur les membres, ni identifiant, ni note).
  UUID inconnu : 404 ; **brouillon : 404 avec `code: "MASS_NOT_PUBLISHED"`** (« Ce programme n'est pas encore publié. »,
  `MassNotPublishedException`, sans rien de la messe), pour que la page publique le dise au lieu de « introuvable ». Le
  statut (rangé `ready`, qui couvre « terminé ») n'est contrôlé qu'à un endroit, `MassRepository::findPublishedByUuid`, qui
  sert les deux lectures publiques (revue de la PR) ; la messe n'est lue qu'une fois, et sa composition seulement après ce
  contrôle : rien n'est chargé d'un brouillon (revue de la PR). Ce code révèle qu'un brouillon existe à
  cet UUID, ce que KAN-11 taisait : choix assumé, l'UUID ne se devine pas (revue de la PR).
- **Anciens liens** (KAN-11, `/public/masses/{jeton}` déjà envoyés) : `GET /api/public/masses/{token}` (jeton de 32
  caractères alphanumériques) renvoie `{data: {uuid}}` (`PublicMassLinkResource`) pour un programme prêt ou terminé. Le lien
  d'un brouillon ne mène nulle part, comme depuis KAN-110 : 404, sans son UUID (`findPublishedByShareToken`, revue de la PR) ;
  jeton inconnu : 404. `share_token` et `is_public` ne servent plus qu'à cela : aucun jeton n'est plus créé
  (`MassRepository::setStatus` ne pose que le statut).
- Requêtes Bruno : `masses/*` par `{{massUuid}}` (rangé par `masses/create`), `public/mass` et `public/mass-lyrics` par
  `massUuid`, `public/legacy-link` (jeton à mettre dans `legacyShareToken`).
- **Vérifié** : `MassAddressTest` (UUID à la création et dans la liste, routes par UUID et en majuscules, numéro refusé, UUID
  inconnu en 404 pour un membre et en 403 pour un compte sans rôle, 404 de toutes les routes qui nomment `{mass}`, lues dans le
  routeur (une route future y entre d'elle-même), pour un UUID inconnu avec un corps valide, copie avec son propre UUID, unicité, migration des messes
  existantes), `PublicMassTest` (lecture par UUID et en majuscules, brouillon en 404 avec son code, UUID inconnu ou mal formé,
  ancien lien vers l'UUID d'une messe prête, 404 pour celui d'un brouillon, une seule lecture de la messe, limite de 60
  appels), valeur qui n'est pas un UUID jamais cherchée,
  `MassStatusTest` (programme prêt lisible à l'adresse, plus de jeton créé), tous les tests des messes passés aux UUID.

### Structure des messes (KAN-107, lot 6, premier temps)

- Décisions du cadrage du lot 6 (2 décembre 2026) : **une seule structure**, celle de la chorale, réglée par l'admin et la
  secrétaire (« Réglages des messes ») ; chaque élément a un libellé, un type (`MassElementKind` : `chant`, `lecture`,
  `priere`, `annonce`, `antienne`, `autre`), la catégorie de l'ordinaire d'un chant (KAN-95, pour les suggestions de KAN-108),
  « Dimanche seulement » (servira à KAN-106) et ce qu'il accepte en plus de son contenu : un chant facultatif pour un élément
  non chanté (psaume, prière universelle : `allows_song`), un texte pour un chant (Credo, Pater : `allows_text`). Une nouvelle
  messe **recopie** la structure (libellés copiés) ; ses éléments vivent ensuite sans elle. Le second temps (ajouter, retirer,
  déplacer des éléments dans une messe, saisir un texte) suivra.
- **Modèle** : `mass_part_types` (`MassPartType`, nom gardé) est la structure : `name` (le libellé, unique), `position`,
  `kind`, `song_category_id` (`nullOnDelete`), `sunday_only`, `allows_song`, `allows_text`. `mass_parts` (`MassPart`) porte la
  copie : `position`, `label`, `kind`, `song_category_id`, `allows_song`, `allows_text`, `text` ; `mass_part_type_id` devient
  facultatif (`nullOnDelete` : retirer un élément de la structure laisse les messes intactes). `prayer_id` et `antiphon`,
  jamais saisis, sont retirés. `Mass::parts()` se lit par `position` puis identifiant.
- **Migration** `2026_12_02_000011` : la structure de la CFF, 21 éléments (Chant d'entrée, Kyrie, Gloria, 1re lecture, Psaume,
  2e lecture, Acclamation, Évangile, Credo, Prière universelle, Quête, Offertoire, Sanctus, Anamnèse, Pater noster, Paix,
  Agnus Dei, Communion (chant 1), Communion (chant 2), Action de grâce, Envoi), catégories reprises par leur nom dans
  l'ordinaire ; « Entrée » devient « Chant d'entrée » et « Communion », « Communion (chant 1) », sous le même identifiant ; un
  type hors de cette liste reste un chant, après l'Envoi. Les parties existantes reçoivent la copie de leur élément et leur
  place (ordre de création, comme avant), chants et ordres de chant gardés. Elle s'arrête, sans rien changer, si une partie a
  une prière ou une antienne, ou si les deux noms d'un renommage existent. Son `down()` rend les sept parties de KAN-21 et
  s'arrête s'il existe des éléments sans équivalent (messes créées avec la structure).
- **Routes** (`MassStructureController`, `MassPartTypePolicy`, rôle contrôlé avec la classe) : `GET /api/mass-structure` (trois
  rôles, `MassStructureElementResource` : `id`, `label`, `kind`, `category` `{id, name}` ou null, `sunday_only`, `allows_song`,
  `allows_text`) et `PUT /api/mass-structure` (admin et secrétaire, `UpdateMassStructureRequest`) : `{elements: [...]}`, la
  liste complète dans l'ordre (1 à 50) ; un élément sans `id` est créé, un élément absent retiré. Libellé obligatoire, 100
  caractères, unique sans casse ni accents ; catégorie de l'ordinaire seulement ; ce qu'un élément accepte est ramené à son
  type (un chant accepte toujours un chant, un autre élément toujours un texte), et la catégorie n'est gardée que pour un élément
  qui accepte un chant. Éléments verrouillés pendant l'enregistrement (`allForUpdate`) ; un élément retiré entre la validation
  et ce verrou donne un 422. Deux libellés échangés d'un envoi passent (noms provisoires avant l'index unique).
  **Piège relevé** : `validated()` reconstruit la liste règle par règle, et un élément sans `id` arrive après les autres ;
  `toDTOs()` trie par rang avant de lire l'ordre.
- **Réponses** : un élément de messe (`MassPartResource`) porte `position`, `label`, `kind`, `category_id`, `allows_song`,
  `allows_text`, `text` ; **`type` a disparu** (le libellé copié le remplace). Programme, PPTX, programme public, historique
  d'un chant (`SongUsageRepository`) et paroles publiques lisent le libellé (« Chant d'entrée · Refrain »). Pour l'instant, le
  programme (et le PPTX) ne liste que les éléments qui acceptent un chant : les lectures et les annonces y viendront avec leur
  texte (KAN-112). La liste des messes compte les éléments qui acceptent un chant (`parts_count`, 18 pour la structure de
  départ) et ceux qui en ont un (`ready_parts_count`). La duplication (KAN-24) recopie place, libellé, type, catégorie, ce
  qu'accepte l'élément et son texte.
- Requêtes Bruno `mass-structure/list` (range `structureElements`) et `mass-structure/update`.
- **Vérifié** : `MassStructureTest` (structure de départ et ses types, trois rôles en lecture, admin et secrétaire en
  modification, membre refusé, ce qu'un élément accepte ramené à son type, échange de deux libellés, messes existantes
  inchangées, nouvelle messe copiant la structure du moment, dix listes invalides, catégorie hors de l'ordinaire, élément en
  double, verrou sous PostgreSQL), `MassStructureMigrationTest` (retour aux sept parties, parties existantes devenues des
  éléments chantés avec leurs chants, arrêt sur une antienne saisie, retour arrière refusé avec des éléments nouveaux ; la
  conservation des parties ne se vérifie que sous PostgreSQL : sous SQLite, ajouter une clé étrangère reconstruit la table et,
  dans la transaction d'un test, la cascade viderait les parties), tous les tests des messes passés aux libellés de la
  structure.

### Éléments d'une messe (KAN-107, second temps)

- Dans une messe, on ajoute, retire et déplace des éléments, et on saisit le texte de ceux qui en portent (décisions du
  cadrage du lot 6). Routes du groupe `masses`, ouvertes aux trois rôles comme la modification d'une messe
  (`MassPolicy::update`, rôle contrôlé avec la classe sur la route puis dans la requête) ; chaque réponse est la messe composée :
  - `POST /api/masses/{mass}/parts` (`AddMassPartAction`, `AddMassPartRequest`) : `{label, kind, category_id, allows_song,
    allows_text}`, ramenés au type comme la structure ; l'élément prend la dernière place (on le déplace ensuite). 100
    éléments au plus par messe ;
  - `PUT /api/masses/{mass}/parts/{part}` (`UpdateMassPartAction`, `UpdateMassPartRequest`) : `label` (100 caractères) et
    `text` (20 000), l'un ou l'autre ou les deux (rien : 422) ; un texte vide le retire. Un texte sur un élément qui n'en porte
    pas (`allows_text` faux : un chant non récité) : 422 sur `text` ;
  - `DELETE /api/masses/{mass}/parts/{part}` (`RemoveMassPartAction`) : l'élément part avec son chant et son ordre de chant
    (cascades) ; les autres sont renumérotés dans leur ordre. La structure ne change pas ;
  - `PUT /api/masses/{mass}/parts/order` (`SetMassPartOrderAction`, `SetMassPartOrderRequest`) : `part_ids`, chaque élément
    de la messe une fois ; une liste incomplète ou un élément d'une autre messe donne un 422 (« Les éléments de la messe ont
    changé entre-temps : rechargez la page. »), un doublon aussi.
- Verrous : ajout, retrait et déplacement verrouillent la messe (`findByIdForUpdate`) avant de relire ses éléments ; la
  modification d'un élément le verrouille (`findPartOfMassForUpdate`, comme sa composition). Un élément d'une autre messe
  donne un 404. Le 404 des quatre routes pour un UUID inconnu est vérifié avec les autres (`MassAddressTest`).
- Un chant ne va qu'à un élément qui en accepte un : `PUT …/parts/{part}/song` refuse une lecture ou une annonce (422 sur
  `song_id`, « Cet élément ne reçoit pas de chant. ») ; le psaume et la prière universelle de départ l'acceptent.
- Requêtes Bruno `masses/parts-add` (range `addedPartId`), `parts-update`, `parts-order`, `parts-remove`.
- **Vérifié** : `MassPartsTest` (ajout en dernier avec ce qu'il accepte, catégorie d'un chant gardée, quatre saisies
  invalides, texte et libellé enregistrés puis texte vidé, texte d'un Credo accepté et d'un Kyrie refusé, modification vide
  refusée, retrait avec le chant et renumérotation, structure intacte, ordre inversé, listes incomplète, étrangère et en
  double refusées, chant refusé sur une lecture et accepté sur le psaume, élément d'une autre messe, trois rôles, sans rôle et
  invité, verrou sous PostgreSQL), `MassAddressTest` (quinze routes `{mass}`) ; tests des messes sous SQLite et PostgreSQL.

### Heure d'une messe et messe dominicale (KAN-106, lot 6)

- Décisions du cadrage du lot 6 (2 décembre 2026) : à la création, une **heure** facultative et une case **« Messe
  dominicale »**, cochée d'office un dimanche ou un samedi soir et modifiable, qui décide des éléments « Dimanche seulement »
  de la structure (KAN-107 : Gloria, 2e lecture, Credo) ; l'heure par défaut est un réglage de la chorale, dans « Réglages
  des messes ».
- **Modèle** : `masses.time` (heure, facultative) et `masses.is_sunday_mass` (booléen, faux par défaut), migration
  `2026_12_02_000012` : les messes existantes restent sans heure, celles d'un dimanche deviennent dominicales (une messe
  anticipée du samedi ne se reconnaît pas sans heure). `Mass::time` se lit « HH:MM » (PostgreSQL rend les secondes).
- **Champs** (`MassRequest`, création, duplication et modification) : `time` (`HH:MM`, de 00:00 à 23:59 ; `null` : sans
  heure) et `is_sunday_mass` (booléen), facultatifs ; messages en français. Leur absence a un sens propre à chaque route
  (`MassDTO::setsTime`, `isSundayMass` à null) :
  - **création** (`CreateMassAction`) : sans `time`, l'heure habituelle de la chorale (null tant qu'elle n'est pas réglée) ;
    sans `is_sunday_mass`, vraie un dimanche ou un samedi à partir de 16 h (`LiturgicalCalendar::isSundayMassByDefault`,
    `SATURDAY_EVENING`), avec l'heure envoyée ou l'heure habituelle. Une messe qui n'est pas dominicale ne reçoit pas les
    éléments `sunday_only` (`MassRepository::createParts`), les autres gardent leur ordre (positions 1 à 18) ;
  - **duplication** (`DuplicateMassAction`) : sans valeur, l'heure et la case de la source (« la duplication recopie l'heure
    et la case »), même pour une date en semaine : la case n'est pas recalculée d'après la date, puisque la copie garde les
    éléments de la source (l'écran envoie la case qu'il propose d'après la nouvelle date ; revue de la PR) ; les éléments sont ceux de la source, quelle que soit la case ;
  - **modification** (`UpdateMassAction`) : sans valeur, inchangées ; les éléments ne changent pas, même quand la case change.
- **Réglages de la chorale** : table `choir_settings` (migration `2026_12_02_000013`, une ligne par réglage, `key` et `value`
  en JSON, `ChoirSetting`), clés et valeurs par défaut dans `App\Support\ChoirSettings` (une valeur rangée invalide se lit
  comme l'absence de réglage). Seul réglage pour l'instant : `mass_time`. `GET /api/choir-settings` (trois rôles : la création
  propose l'heure habituelle) et `PATCH /api/choir-settings` (admin et secrétaire, `ChoirSettingPolicy`, rôle contrôlé avec la
  classe ; seules les clés envoyées changent, une clé inconnue donne un 422 « Ce réglage n'existe pas. »), réponse
  `ChoirSettingsResource`. Enregistrement par `upsert` (une requête par réglage, sans erreur sur la clé si deux
  enregistrements se croisent) ; celui du constructeur de requêtes d'Eloquent pose `created_at` et `updated_at` (revue de la PR). Changer l'heure habituelle ne touche pas les messes déjà créées. « mass-settings » reste la
  route des messes chantées (KAN-99).
- **Réponses** : `time` et `is_sunday_mass` dans `MassResource` (liste, fiche, création, duplication, modification) et dans
  le programme (`MassProgramResource`) ; `time` seul dans le programme public. **Liste** : le même jour, par heure, les messes
  sans heure après les autres (même ordre sous PostgreSQL et SQLite), puis par création ; une fois passées, de la plus
  tardive à la plus matinale.
- Requêtes Bruno `choir-settings/show` et `update` ; `masses/create`, `duplicate` et `update` documentent les deux champs
  (`create` et `duplicate` testaient encore les sept parties d'avant KAN-107 : corrigés).
- **Vérifié** : `MassTimeTest` (création avec heure et case, heure habituelle reprise ou remplacée par `null`, case proposée
  pour cinq cas de date et d'heure, heure habituelle comptée pour la case, messe de semaine sans les éléments du dimanche,
  case qui décide des éléments, sept saisies invalides, duplication qui recopie ou prend les valeurs envoyées (messe du
  dimanche copiée en semaine comprise), modification,
  tri du même jour dans les deux onglets, programmes, migration des messes existantes), `ChoirSettingsTest` (lecture par les
  trois rôles, réglage par l'admin et la secrétaire puis retrait, membre refusé, envoi vide, cinq saisies invalides dont une
  clé inconnue, messes existantes inchangées, dates de l'enregistrement, valeur rangée invalide, sans rôle, en attente, invité),
  `LiturgicalCalendarTest` (huit cas de messe dominicale proposée), `PublicMassTest` mis à jour ; suite complète sous SQLite
  (1637 réussis, 14 ignorés) et sous PostgreSQL (1637 réussis), `pint --test` ; migrations jouées sur la base de dev.

### Lectures du jour de l'AELF (KAN-109, lot 6)

- Décisions du cadrage du lot 6 (2 décembre 2026) : calendrier `afrique` par défaut, réglable ; lectures récupérées à la
  création et à la demande, **copiées** dans la messe (le programme ne dépend plus de l'AELF ensuite) ; la messe se crée même
  si l'AELF ne répond pas ; une messe anticipée du samedi soir prend les lectures du dimanche ; le nom du jour est proposé à
  la création ; le texte complet reste aux membres, le public voit la référence et le titre.
- **API de l'AELF** (vérifiée le 2 décembre 2026, sans clé) : `GET https://api.aelf.org/v1/messes/{AAAA-MM-JJ}/{calendrier}`,
  qui donne `informations` (nom du jour, semaine, jour) et `messes` (une ou plusieurs, chacune avec ses `lectures` :
  `type`, `ref`, `titre`, `intro_lue`, `contenu` en HTML, `refrain_psalmique`, `verset_evangile`, `ref_verset`). Calendriers
  acceptés : `afrique`, `belgique`, `canada`, `france`, `luxembourg`, `monaco`, `romain`, `suisse` (un autre : 404). Les
  conditions de réutilisation des textes n'ont pas été trouvées (point du ticket) : d'où le texte réservé aux membres.
- **Client** (`App\Services\AelfService`) : appel côté serveur, délai maximal `kantica.aelf.timeout` (6 s, connexion 3 s),
  jour lu (nom et lectures nettoyées, `AelfDayDTO::toArray`, pas la réponse brute en HTML) gardé en cache par date et
  calendrier (`kantica.aelf.cache_hours`, 24 h ; une erreur ou un jour sans lecture jamais, l'AELF pouvant publier ses lectures
  plus tard ; des tableaux, le cache ne relisant pas d'objets) ; **coupe-circuit** : après un échec, l'AELF n'est plus
  appelée pendant une minute (clé `aelf:pause`, les jours en cache restent servis), pour qu'une panne ne retienne pas un
  worker PHP-FPM par appel jusqu'au délai maximal (pool commun ; revue de la PR) ; toute
  erreur (délai, réseau, statut, réponse illisible) lève `AelfUnavailableException` (503, `code: AELF_UNAVAILABLE`, « L'AELF
  ne répond pas pour l'instant : réessayez dans un moment. »). `kantica.aelf.enabled` (`KANTICA_AELF_ENABLED`) coupe tout
  appel : **faux dans `phpunit.xml`** ; les tests qui l'allument simulent l'AELF (`Http::fake`), et `Tests\TestCase`
  interdit désormais tout appel réseau non simulé (`Http::preventStrayRequests`). Variables dans `.env.example`.
- **Lecture d'une réponse** (`App\Support\AelfDay`, `AelfText`) : la « Messe du jour » quand le jour en a plusieurs (Noël,
  Pâques), sinon la première qui a des lectures ; la première lecture de chaque type (`lecture_1`, `psaume` ou un `cantique`
  qui en tient lieu, `lecture_2`, `evangile`) ; l'acclamation est le verset de l'Évangile. Texte HTML rendu en texte simple
  (un retour à la ligne du code HTML n'est qu'un espace, `<br />` une ligne, `</p>` une ligne vide, espaces insécables
  intérieurs gardés) ; une lecture et l'Évangile commencent par leur introduction (« Lecture du livre du prophète Isaïe ») ;
  le psaume porte son refrain en titre et « Ps » devant sa référence ; une référence est coupée à 255 caractères, la taille
  de sa colonne (revue de la PR). Nom proposé : « 2ème Dimanche de l'Avent (semaine II
  du Psautier) » devient « 2e dimanche de l'Avent », un jour de semaine sans fête « Mercredi de la 1re semaine de l'Avent ».
- **Modèle** (migration `2026_12_02_000014`) : `mass_part_types.reading` et `mass_parts.reading` (énumération
  `MassReading` : `lecture_1`, `psaume`, `lecture_2`, `acclamation`, `evangile`), `mass_parts.reference` et `mass_parts.title`.
  Les éléments de départ sont reconnus par leur libellé (sans casse ni accents) et les parties des messes existantes reçoivent
  la lecture de leur élément ; l'acclamation accepte désormais un texte (le verset). Une nouvelle messe recopie la lecture de
  chaque élément ; un élément ajouté depuis la structure aussi (`reading` de `POST …/parts`).
- **Structure** : `reading` dans `MassStructureElementResource` et `PUT /api/mass-structure` (une lecture une seule fois,
  422 « Cette lecture est déjà reçue par un autre élément. » ; un élément qui en reçoit une accepte un texte). Absent de la
  requête (écran d'avant KAN-109), chaque élément existant garde la sienne.
- **Remplissage** (`App\Services\MassReadingsService`) : jour des lectures `LiturgicalCalendar::readingsDate` (celui de la
  messe, le dimanche pour une messe dominicale du samedi), calendrier de la chorale ; appel à l'AELF hors transaction, puis
  la messe est relue sous verrou (`findByIdForUpdate`) : si sa date ou sa case ont changé pendant l'appel au point de
  changer le jour des lectures, rien n'est écrit (`outdated`, revue de la PR) ; sinon les éléments qui reçoivent une lecture,
  verrouillés, prennent sa référence, son titre et son texte (`setReading`) ; une lecture absente ce jour-là vide son
  élément. `fill` lève l'indisponibilité, `tryFill` la rend en statut
  (`MassReadingsStatus` : `fetched`, `unavailable`, `missing`, `not_needed`, `outdated`).
- **Routes** :
  - `POST /api/masses/{mass}/readings` (`FetchMassReadingsAction`, `FetchMassReadingsRequest`, comme la modification : trois
    rôles, 403 avant 404) : remplace les lectures, réponse la messe composée ; 503 si l'AELF ne répond pas (rien ne change) ;
    422 sur `readings` sans lecture ce jour-là (« L'AELF ne donne pas de lectures pour ce jour. »), sans élément qui en
    reçoive (sans appeler l'AELF), ou quand la date a changé pendant l'appel (« La date de la messe a changé pendant la
    récupération des lectures : réessayez. ») ;
  - **création et duplication** (`CreateMassAction`, `DuplicateMassAction`, qui rendent maintenant `CreatedMassDTO`) :
    lectures récupérées après l'enregistrement, hors transaction, `tryFill` ; `meta.readings` de la réponse dit l'issue. La
    copie ne reprend pas les lectures de la source (`copyPart` vide référence, titre et texte d'un élément de lecture).
    `tryFill` rend `unavailable` pour toute erreur, journalisée (`report`) : la messe est déjà enregistrée, une erreur 500
    ferait réessayer le client et créer un doublon (revue de la PR). La réponse attend la récupération (6 s au plus, aussitôt
    pendant le coupe-circuit) : choix du cadrage, pour que la messe s'ouvre avec ses lectures ; une file de tâches viendra si
    la préprod montre des créations lentes. `KANTICA_AELF_ENABLED=false` (tests) donne aussi `unavailable` ;
  - **modification** (`UpdateMassAction`, `PUT /api/masses/{mass}`) : quand la date ou la case changent le jour des
    lectures, celles de l'ancien jour sont vidées dans la transaction de la modification (messe verrouillée), puis
    récupérées pour le nouveau jour (`tryFill`), et la réponse en donne l'issue (`meta.readings`, absent si le jour n'a pas
    changé ; `UpdatedMassDTO`) ; si l'AELF ne répond pas, les éléments restent vides plutôt que de montrer, jusque sur le
    programme public, les lectures d'un autre jour (revue de la PR) ;
  - `GET /api/liturgical-days/{date}?is_sunday_mass=` (`ShowLiturgicalDayAction`, `LiturgicalDayResource`, trois rôles) :
    `{date, name}`, le nom proposé par l'AELF (le dimanche pour une messe dominicale du samedi) ; 503 si l'AELF ne répond pas ;
    une date à moins de deux ans du jour de la chorale (422 « La date doit être à moins de deux ans d'aujourd'hui. » :
    chaque date nouvelle appelle l'AELF et prend une place en cache, revue de la PR).
  - **Limite d'appels** (revue de la PR) : les routes qui appellent l'AELF (jour liturgique, récupération des lectures,
    création, duplication et modification d'une messe) partagent un compteur par compte, 30 appels par minute en tout
    (`throttle:30,1,aelf` : sans le préfixe, toutes les routes en `throttle:30,1` partageraient le même compteur).
  - Réglages de la chorale : `aelf_zone` (`afrique` par défaut, un des huit calendriers, 422 « Ce calendrier liturgique
    n'existe pas. »).
- **Réponses** : un élément de messe porte `reading`, `reference`, `title`. Le **programme public** (`ShowPublicMassAction`,
  `PublicMassPartDTO`) donne, dans l'ordre, les éléments chantés projetés et les lectures du jour, chacun `{id, name, title,
  reference, reading_title}` (`title` : le chant ; `reading_title` : le titre de la lecture, le refrain du psaume), **jamais
  leur texte**. Le programme des membres et le PPTX ne changent pas encore (KAN-112).
- Requêtes Bruno `masses/readings`, `liturgical-days/show` ; `choir-settings/show` et `update`, `masses/create` documentés.
- **Vérifié** : `MassReadingsTest` (24 tests : remplissage et texte nettoyé, jour sans 2e lecture, nouvelle récupération et
  cache du jour lu, jour sans lecture non gardé, date changée pendant l'appel puis nouvel essai, compteur commun de 30 appels,
  lectures remplacées ou vidées quand la date de la messe change, erreur inattendue journalisée sans faire échouer la création, samedi dominical, calendrier de la chorale, messe du jour parmi plusieurs, trois pannes de l'AELF dont le délai
  dépassé sans mise en cache de l'échec puis coupe-circuit d'une minute, appels coupés, jour sans lecture, messe sans élément de lecture, création et
  duplication avec `meta.readings`, programme public sans texte, droits), `LiturgicalDayTest` (nom proposé, samedi
  dominical, panne, dates invalides, fenêtre de deux ans, limite de 30 appels, droits), `AelfDayTest` (neuf noms, lectures retenues, messe retenue, nettoyage),
  `MassStructureTest` (lectures de la structure de départ, déplacement d'une lecture, lecture en double refusée, structure
  envoyée sans `reading`), `MassReadingsMigrationTest`, `MassPartsTest`, `ChoirSettingsTest` (calendrier) ; analyse des vraies
  réponses de l'AELF du 2 décembre, du 6, du 8 et du 25 décembre 2026 et du 28 mars 2027 (relevées hors du dépôt, jamais
  enregistrées) ; suite complète sous SQLite (1668 réussis, 14 ignorés) et sous PostgreSQL (1682 réussis), `pint --test` ;
  migration jouée sur la base de dev, AELF joint depuis le conteneur du back. En préprod (3 décembre 2026) : « Nouvelle
  messe » propose « 2e dimanche de l'Avent » pour le 6 décembre, nom de l'AELF jointe depuis Railway (rien créé).

### Suggestions de chants (KAN-108, lot 6)

- Décisions du cadrage du lot 6 (2 décembre 2026) : dans le choix d'un chant pour un élément d'une messe, viennent d'abord
  les chants qui ont la catégorie de l'élément (l'ordinaire de la liturgie, KAN-95 : « Kyrie » pour le Kyrie) **et** le temps
  liturgique de la messe, puis ceux qui ont **l'un des deux**, puis le reste ; un repère « Suggéré » sur les deux premiers
  groupes ; les thèmes (Marial…) ne comptent pas. Avec une recherche, son ordre passe d'abord ; « Chanté le … » s'affiche
  sans changer l'ordre.
- `GET /api/songs` reçoit `suggest_category` (une catégorie de l'ordinaire, 18 chiffres au plus, 422 « La catégorie de
  l'élément n'existe pas dans l'ordinaire de la liturgie. » sinon, un thème compris) et `suggest_season` (`LiturgicalSeason` :
  `advent`, `christmas`, `lent`, `easter`, `ordinary` ; 422 sinon). `ListSongsDTO::suggests()`.
- `SongRepository::orderBySuggestion` : `suggestion_rank`, la somme de deux `case when exists` sur `song_song_category`
  (la catégorie de l'élément, la catégorie du temps retrouvée par son `code`), même expression sous PostgreSQL et SQLite ;
  ordre : rang de la recherche quand il y en a une, puis `suggestion_rank` décroissant, puis la page du livret choisi, le
  titre et l'identifiant. Rien n'est retiré : filtres, recherche et pagination s'appliquent comme avant. Un temps dont la
  catégorie est introuvable (base abîmée) est ignoré, sans erreur, et journalisé (`Log::warning`, revue de la PR).
- Chaque ligne (`SongListItemResource`) porte `suggested` (rang d'au moins 1), toujours faux sans contexte.
- Requête Bruno `songs/list` documentée.
- **Vérifié** : `SongSuggestionsTest` (ordre en trois groupes avec un thème qui ne compte pas, temps seul, sans contexte,
  recherche d'abord, cumul avec un filtre de catégories, trois contextes invalides, thème refusé, temps sans catégorie
  ignoré et journalisé, nombre de requêtes indépendant du nombre de chants), `ListSongsTest` (format
  d'une ligne) ; suite complète sous SQLite (1676 réussis, 14 ignorés) et sous PostgreSQL (1690 réussis), `pint --test`.

### Programme et PPTX sur tous les éléments (KAN-112, lot 6)

- Décisions du cadrage du lot 6 (2 décembre 2026) : les éléments dans leur ordre, le surtitre d'une diapositive est le
  libellé de l'élément ; le refrain du psaume a sa diapositive ; une case « Projeter », décochée par défaut, pour une annonce,
  une prière ou une antienne ; les lectures ne sont pas projetées ; l'aperçu dit pourquoi un élément n'est pas projeté.
- **Modèle** : `mass_parts.projected` (migration `2026_12_02_000015`, faux par défaut), dans `MassPartResource` ; `PUT
  /api/masses/{mass}/parts/{part}` le reçoit (`projected`, booléen), 422 « Seules une annonce, une prière ou une antienne se
  projettent au choix. » pour un autre élément (`MassElementKind::isProjectable`) ; la duplication le recopie. Un envoi
  vide répond « Envoyez un libellé, un texte ou « Projeter ». » (sur `label`, que l'éditeur du front montre ; revue de la PR).
- **Moteur** (`MassProgramBuilder`) : tous les éléments, dans leur ordre, numérotés de 1 à n. Un chant (ou tout élément qui en
  a un) : ses strophes cochées, comme avant ; le psaume (lecture `psaume`, KAN-109) sans chant : son refrain (titre de la
  lecture) sur une diapositive « Psaume · Refrain » ; une annonce, une prière ou une antienne cochée : son texte sous son
  libellé, après son chant s'il en a un (refrain de la prière universelle) ; une lecture : jamais. Textes découpés comme des
  paroles (`SlideLyrics`). Sans diapositive, la raison (`ProgramSkipReason` : `no_song`, `no_section`, `reading`,
  `not_projected`, `no_text`, `no_refrain`, `not_projectable`) ; « Projeter » coché sans texte donne `no_text`, même avec un
  chant sans strophe cochée (c'est le texte que la personne a demandé de projeter ; texte projeté calculé à un seul endroit,
  avec ou sans strophe cochée, revue de la PR). `MassProgramPartDTO` porte `kind`, `projected`, `sung` (un chant projeté)
  et `skipReason`.
- **Réponses** : `GET /api/masses/{mass}/program` (`MassProgramResource`) donne `kind`, `projected` et `skip_reason` de chaque
  élément ; le PPTX suit les mêmes diapositives (gabarit inchangé), et refuse une messe sans rien à projeter (422 « Rien à
  projeter : choisissez un chant et une strophe à chanter, ou cochez « Projeter » sur une annonce ou une prière. »). Le
  programme public ne garde comme chants que les éléments qui projettent un chant (`sung`).
- Requêtes Bruno `masses/program` et `parts-update` documentées.
- **Vérifié** : `MassProgramElementsTest` (refrain du psaume, psaume chanté, annonce non cochée puis cochée puis sans texte,
  lecture jamais projetée, prière universelle chantée et cochée, prière dont le chant n'a aucune strophe cochée, « Projeter » refusé ailleurs, PPTX d'une messe sans chant et
  refus d'une messe vide, programme public, copie, messe d'avant la structure), `MassProgramTest` et `GenerateMassPptxTest`
  mis à jour (21 éléments, raisons) ; suite complète sous SQLite (1686 réussis, 14 ignorés) et sous PostgreSQL (1700
  réussis), `pint --test` ; migration jouée sur la base de dev.

### Suivre la messe : déroulé complet du programme public (KAN-111, lot 6)

- Décisions du cadrage du lot 6 (2 décembre 2026) : sur `/masses/{uuid}` (front), une longue page avec un sommaire, les
  paroles dans l'ordre de chant, les lectures, prières et annonces ; taille du texte et mode sombre ; écran maintenu allumé
  quand c'est possible ; pas de mode « Projeter ». La page reste lisible sans connexion, sauf un brouillon.
- `GET /api/public/masses/{uuid}` donne le déroulé complet en une réponse (`ShowPublicMassAction`, `PublicMassPartDTO`,
  `PublicMassResource`) : pour chaque élément, dans l'ordre, `kind` ; le chant projeté avec `title`, `author` et `sections`
  (paroles cochées dans l'ordre de chant, refrain répété compris : `MassSongLyrics`, partagé avec les paroles publiques de
  `ShowPublicMassLyricsAction`) ; la lecture du jour (`reference`, `reading_title`), jamais son texte (décision de KAN-109) ;
  le `text` d'une annonce ou d'une prière (préparé par la chorale). Un élément sans rien à montrer n'apparaît pas (un Credo
  récité sans chant non plus). Rien des membres (ni animateurs, ni créateur). Le lien « Paroles » d'avant reste servi.
- Le programme des membres se lit dans la composition (`GET /api/masses/{uuid}`), qui a déjà tout (textes des lectures
  compris).
- Requête Bruno `public/mass` documentée.
- **Vérifié** : `PublicMassFollowTest` (chant et ses paroles, lecture sans texte, psaume et son refrain, prière universelle
  chantée avec son texte, annonce, éléments vides et Credo récité absents, aucun nom de membre malgré un animateur),
  `PublicMassTest` (paroles dans l'ordre de chant du déroulé), `MassReadingsTest` et `MassProgramElementsTest` mis à jour ;
  suite complète sous SQLite (1687 réussis, 14 ignorés) et sous PostgreSQL (1701 réussis), `pint --test`.

### Diapositives enregistrées (KAN-124, lot 9)

- Décisions du cadrage du lot 9 (5 décembre 2026) : les diapositives d'une messe sont **enregistrées**, générées d'après le
  programme à la première ouverture de l'écran « Diapositives » (ou au premier PPTX, KAN-128), puis retouchées à la main
  dans l'éditeur (KAN-125 à KAN-127). Une diapositive **non retouchée suit la messe** ; une diapositive **retouchée n'est
  jamais changée sans la personne** : « À mettre à jour » (« Mettre à jour » ou « Garder mes retouches ») quand la messe
  change ce qu'elle montre, « Retirée de la messe » (« Supprimer » ou « Garder ») quand sa source quitte la messe. Une
  diapositive **ajoutée** n'est jamais touchée. Ordre du programme ; une diapositive ajoutée ou déplacée reste derrière
  celle qu'elle suit. Une diapositive générée supprimée ne revient pas. « Réinitialiser les diapositives » repart du
  programme. La duplication d'une messe (KAN-24) ne copie pas ses diapositives.
- **Modèle** (migration `2026_12_05_900001`) : `mass_slides` (`MassSlide`, `HasUuids` sur `uuid`, `SoftDeletes`) : `mass_id`
  (cascade : les diapositives partent avec leur messe), `position` (1 à n), `origin` (`MassSlideOrigin` : `generated`,
  `added`), la source d'une diapositive générée (`mass_part_id`, `nullOnDelete`, et `source_key` : une seule diapositive par
  source, index unique), `source_hash` (empreinte du texte généré dont elle est partie, ou que la personne a gardé),
  `retouched`, `moved` (déplacée à la main, posé par KAN-126) et `objects` (JSON).
- **Contenu** (`App\Support\SlideTemplate`) : la liste des objets, dans l'ordre d'empilement (le premier dessous), positions
  et tailles en pixels d'une diapositive de 1280 × 720 (« Grand écran » de PowerPoint à 96 ppp), tailles de police en points.
  Une zone de texte (`type` `text`) a un **seul style** : `font` (`Cormorant Garamond` ou `Source Sans 3`), `size`, `bold`,
  `italic`, `color` (`#rrggbb`), `align`, `uppercase`, `letter_spacing` (points), `line_height`. Une diapositive générée a
  deux objets, au gabarit du PPTX (`MassSlideDeck`) : `label` (surtitre, Source Sans 3 gras 20 pt `#e7c766`, capitales,
  espacement 2 pt ; 90, 154, 1100 × 50) et `lyrics` (paroles, Cormorant Garamond blanc à la taille de `SlideLyrics`,
  interligne 1,335 ; 90, 215, 1100 × 465). Positions de l'aperçu du front, relevées sur la maquette (le PPTX de KAN-19 posait
  le surtitre à 152) : le dessin de l'écran fait foi, le PPTX s'y accorde depuis KAN-128. Une diapositive générée non retouchée reprend le
  gabarit à chaque mise à jour : le changer la refait. Fond et logo restent ceux du masque, communs à toutes les
  diapositives. JSON écrit `1.0` comme `1` : un `line_height` de 1 revient entier.
- **Source** : `MassProgramBuilder` donne à chaque diapositive du programme sa clé (`MassProgramSlideDTO::$sourceKey`, que le
  programme ne renvoie pas) : `song:{strophe}:{rang}:{page}` (le rang compte les apparitions de la strophe dans l'ordre de
  chant, cochées ou non : décocher le 1er refrain ne fait pas passer les retouches du 2e sur un autre), `refrain:{page}`
  (refrain du psaume), `text:{page}` (texte projeté). La source est l'élément plus la clé ; changer le chant d'un élément
  change ses sources. Empreinte (`SlideTemplate::fingerprint`) : `sha1` du surtitre, des lignes et de la taille.
- **Mise à jour** (`App\Support\MassSlideSync`, sans écriture ; `MassSlideService::synchronize` verrouille la messe, relit son
  programme, puis enregistre par `MassSlideRepository::save`, qui n'écrit que les lignes changées) :
  - une source sans diapositive reçoit la sienne (à la première ouverture, toutes) ;
  - une diapositive générée non retouchée est refaite d'après sa source, et effacée quand sa source disparaît ;
  - une diapositive retouchée garde son contenu : `outdated` si l'empreinte de sa source a changé, `removed` si sa source a
    disparu (élément retiré, strophe décochée, chant changé) ;
  - supprimée, une diapositive générée reste en corbeille (`deleted_at`) tant que sa source existe : elle ne revient pas.
    L'ouverture de l'écran (`GET`) efface pour de bon la corbeille qui ne bloque plus rien (diapositives ajoutées, ou dont la
    source a disparu) ; les actions ne la vident pas, pour qu'« Annuler » (KAN-126) puisse les remettre ;
  - ordre : les diapositives générées dans l'ordre du programme ; une diapositive ajoutée, déplacée ou retirée de la messe
    reste derrière celle qui la précède parmi les premières (au début, sans elle) ; rangs renumérotés de 1 à n.
  Les statuts se calculent à chaque mise à jour, sans colonne.
- **Routes** (`MassSlideController`) : droit « modifier les messes » sur chaque route (`MassPolicy::update` avec la classe, 403
  avant tout 404), la lecture comprise puisqu'elle enregistre. `{slide}` est l'UUID de la diapositive (`whereUuid`,
  majuscules acceptées) ; une diapositive inconnue, supprimée ou d'une autre messe donne un 404. Chaque action verrouille la
  messe et met ses diapositives à jour dans une transaction avant d'agir ; chaque réponse est la liste des diapositives
  (`MassSlideResource` : `uuid`, `origin`, `part_id`, `retouched`, `status` : `outdated`, `removed` ou `null`, `objects`) :
  - `GET /api/masses/{mass}/slides` (`ShowMassSlidesAction`) ;
  - `POST /api/masses/{mass}/slides/{slide}/refresh` (`RefreshMassSlideAction`, « Mettre à jour ») : contenu refait d'après
    la source, retouches perdues ; diapositive ajoutée ou retirée de la messe : 422 sur `slide` (« Cette diapositive a été
    ajoutée à la main : elle n'a rien à mettre à jour. », « Cette diapositive a été retirée de la messe : elle ne peut plus
    être mise à jour. ») ;
  - `POST /api/masses/{mass}/slides/{slide}/keep` (`KeepMassSlideAction`, « Garder mes retouches » et « Garder ») : une
    diapositive `outdated` range l'empreinte du texte actuel (elle ne redevient « À mettre à jour » que si la messe change
    encore) ; une diapositive `removed` devient une diapositive ajoutée ; sans rien en attente, rien ne change ;
  - `DELETE /api/masses/{mass}/slides/{slide}` (`DeleteMassSlideAction`) : en corbeille ;
  - `POST /api/masses/{mass}/slides/reset` (`ResetMassSlidesAction`, « Réinitialiser les diapositives ») : tout est effacé,
    corbeille comprise, puis généré de nouveau.
- Le PPTX part des diapositives enregistrées depuis KAN-128 (voir « PPTX fidèle aux diapositives (KAN-128, lot 9) ») ;
  l'éditeur enregistre par `PUT /api/masses/{mass}/slides/{slide}` depuis KAN-125 (voir « Retouches des diapositives
  (KAN-125, lot 9) »).
- Requêtes Bruno `masses/slides` (range `slideUuid`), `slides-refresh`, `slides-keep`, `slides-delete`, `slides-reset`.
- **Vérifié** (branche `feature/kan-124-diapositives`) :
  - tests : `MassSlidesTest` (30 : première ouverture au format exact, sources gardées, programme vide, seconde ouverture
    sans écriture, diapositives non retouchées qui suivent la messe, retouchée « À mettre à jour » ou non selon sa source,
    « Mettre à jour », « Garder mes retouches », retouchée retirée de la messe gardée à sa place, élément retiré, 1er refrain
    décoché, « Garder » d'une diapositive retirée, « Garder » sans rien en attente, diapositive générée supprimée qui ne
    revient pas, corbeille vidée à l'ouverture suivante, diapositive ajoutée au début ou derrière une autre, diapositive
    déplacée, réinitialisation, 422 de « Mettre à jour », objets dans le cadre, ni copiées ni gardées après la messe, trois
    rôles, droit retiré (403 avant 404 sur les cinq routes), sans rôle et en attente, invité, messe ou diapositive inconnue,
    supprimée, d'une autre messe, UUID mal formé ou en majuscules, verrou sous PostgreSQL, une diapositive par source),
    `MassAddressTest` (les cinq routes, `{slide}` compris) ; suite complète sous SQLite (1944 réussis, 18 ignorés : verrous
    de PostgreSQL) et sous PostgreSQL (1962 réussis), `pint --test` ;
  - base de dev du lot 9 (migration jouée), appels réels par un jeton de test du membre : 16 diapositives générées, autant que
    le programme, avec les mêmes surtitres, seconde ouverture identique ; suppression, diapositive qui
    ne revient pas à l'ouverture suivante ; diapositive supprimée, UUID inconnu ou mal formé en 404 ; « Mettre à jour » par
    un UUID en majuscules ; diapositive retouchée (en base, l'éditeur venant avec KAN-125) puis libellé de l'élément changé :
    elle passe « À mettre à jour » en gardant ses paroles, les autres suivent ; « Garder mes retouches », puis « Mettre à
    jour » qui rend le texte de la messe ; réinitialisation.
- **Vérifié en préprod** (après la fusion) : commit de la fusion (`31078b4`) déployé le 5 décembre 2026 à 0 h 03 UTC ;
  migration `2026_12_05_900001_create_mass_slides_table` jouée au démarrage à 0 h 04 UTC (journal du déploiement) ; à la
  clôture du lot (7 décembre 2026, back `0a85162` en ligne d'après `/version.txt`), `GET /api/masses/{uuid}/slides`,
  `POST …/slides/reset`, `POST …/slides/{uuid}/refresh` et `…/keep`, `DELETE …/slides/{uuid}` en 401 sans jeton (routes
  présentes).
- **Non vérifié** : en préprod, des appels avec un compte (diapositives générées puis suivies d'après la messe).

### PPTX fidèle aux diapositives (KAN-128, lot 9)

- Décisions du cadrage du lot 9 (5 décembre 2026) : le PPTX **lit les diapositives enregistrées** (KAN-124) et reflète
  l'éditeur (positions, tailles, styles ; chaque ticket suivant y ajoute ce qu'il apporte : images, formes et ordre des
  objets avec KAN-127) ; les polices sont **incluses** dans le fichier, au format que lit PowerPoint, et vérifiées dans
  PowerPoint sur le Mac, où elles ne sont pas installées (repli si l'inclusion échoue : lien « Télécharger les polices ») ;
  « Projeter » s'ajoute côté front. KAN-128 passe avant les retouches (KAN-125 à KAN-127) : le PPTX doit lire les
  diapositives enregistrées avant qu'on puisse les retoucher en préprod.
- **Deux temps** (décidé pendant le lot, le contrôle dans PowerPoint attendant l'utilisateur) : 1) le PPTX fait des
  diapositives enregistrées, calé sur l'écran, polices non incluses comme avant ; 2) l'inclusion des polices (branche
  `feature/kan-128-polices` : `PptxFonts`, `TrueTypeFont`, fichiers TTF dans `resources/fonts`), fusionnée une fois
  vérifiée dans PowerPoint.
- **Premier temps** : `GenerateMassPptxAction` met d'abord les diapositives à jour d'après la messe, comme l'ouverture de
  l'écran (`MassSlideService::synchronize`, messe verrouillée dans une transaction ; la corbeille n'est pas vidée), puis
  dessine les diapositives enregistrées dans leur ordre, sans les supprimées. Une diapositive retouchée qui attend un choix
  (« À mettre à jour », « Retirée de la messe ») part telle qu'enregistrée : le fichier ne la change jamais sans la
  personne, et l'écran attend toujours son choix. Une messe dont l'écran n'a jamais été ouvert reçoit ses diapositives à
  ce moment (générées puis enregistrées) : son fichier est celui d'avant KAN-128, au placement vertical près. Rien à
  projeter : 422 sur `mass`, avec la raison : programme vide (message de KAN-112), ou toutes les diapositives supprimées
  (« Rien à projeter : toutes les diapositives ont été supprimées. Pour les refaire d'après la messe, choisissez
  « Réinitialiser les diapositives » dans l'écran « Diapositives ». »).
- **Dessin** (`MassSlideDeck::build`) : chaque objet `text` devient une zone de texte à sa position et à sa taille (pixels
  d'une diapositive de 1280 × 720), sans marges intérieures ni ajustement automatique, dans l'ordre d'empilement ; un
  paragraphe par ligne (une ligne vide garde sa hauteur), chacun avec le style de la zone : police (hors de la charte :
  Source Sans 3, comme à l'écran), taille arrondie au point, gras, italique, couleur (blanc si mal formée), alignement,
  capitales (texte mis en capitales), espacement des lettres, interligne **exact** (taille × interligne, arrondi au point :
  PhpPresentation n'écrit que des points entiers), langue `fr-FR`, famille de la police (`pitchFamily`). Images et formes
  depuis KAN-127 (voir « Images et formes des diapositives (KAN-127, lot 9) »). Fond et logo restent sur le masque.
- **Placement vertical** : le navigateur centre la hauteur de la police dans l'interligne ; PowerPoint, en interligne exact,
  est supposé poser la ligne de base au bas de l'interligne, moins la descente de la police. Chaque zone est décalée de la
  différence (`MassSlideDeck::verticalShift`) : surtitre à 154 px à l'écran, 158 dans le PPTX ; paroles à 215, 211 ; Source
  Sans 3 de 44 pt en interligne 1,2 à 300, 302. Hauteurs de l'écran **relevées dans Chrome** sur les fichiers de Fontsource
  que charge le front : Cormorant Garamond 924 et 287 sur 1000 ; Source Sans 3 (police variable) 1024 et 400, alors que les
  fichiers d'Adobe déclarent 1000 et 326 (descente que lit PowerPoint).
- Limites connues : interligne arrondi au point (moins de 0,7 px par ligne) ; l'écran force les chiffres alignés
  (`lining-nums`), PowerPoint garde ceux de la police ; une ligne trop longue est coupée par PowerPoint selon ses propres
  mesures ; sans les polices sur l'ordinateur qui projette, PowerPoint les remplace (Times, Calibri…) et rien ne tombe plus
  au même endroit.
- Requête Bruno `masses/pptx` documentée.
- **Vérifié** (branche `feature/kan-128-pptx-fidele`) :
  - tests : `GenerateMassPptxTest` (19 : un clic, premier PPTX qui enregistre les diapositives puis les relit, gabarit et
    positions, logo une fois, section longue, diapositive retouchée exportée telle qu'enregistrée (position, taille, police,
    gras, italique, couleur, alignement, espacement, interligne, ligne vide), retouchée qui attend un choix (« À mettre à
    jour », « Retirée de la messe ») exportée telle qu'enregistrée, ordre et empilement (diapositive ajoutée à
    deux objets, diapositive supprimée absente), messe sans rien à projeter, toutes les diapositives supprimées avec la
    raison, polices nommées avec leur famille et non incluses, nom du fichier, fichier temporaire supprimé, rôles, 404,
    403, invité) ;
  - placement à l'écran : huit diapositives de calibrage (les deux polices, de 20 à 60 pt, interlignes de 1 à 2, gras,
    italique, centré, à droite) rendues par Chrome sans interface avec les polices du front : la ligne de base de chaque
    première ligne tombe à 1 px près de la formule de `verticalShift` ;
  - fichier de calibrage ouvert par l'aperçu de macOS (Quick Look) : il s'ouvre, polices remplacées.
  - back de dev du lot 9, appel réel par un jeton de test du membre : PPTX d'une messe de 16 diapositives enregistrées (un
    couplet supprimé pendant la vérification de KAN-124 reste absent) : 16 diapositives dans le même ordre, aucune police
    incluse, fichier ouvert par Quick Look.
- **Vérifié en préprod** (après la fusion) : commit de la fusion (`0419e9a`) déployé le 5 décembre 2026 à 6 h 37 UTC, sans
  migration ; à la clôture du lot (back `0a85162`, qui contient ce ticket), `GET /api/masses/{uuid}/pptx` en 401 sans jeton.
- **Non vérifié** : le côté PowerPoint du placement vertical (l'accès à PowerPoint n'a pas pu être demandé pendant le lot) ;
  Keynote, Google Slides, PowerPoint pour Windows ; en préprod, un PPTX téléchargé avec un compte.

### Retouches des diapositives (KAN-125, lot 9)

- Décisions du cadrage du lot 9 (5 décembre 2026) : on modifie le texte d'une diapositive directement dessus, retours à la
  ligne compris, et le style d'une zone de texte (police, taille de 8 à 120 pt, gras, italique, couleur, alignement ; **un
  seul style par zone**) ; on ajoute et on supprime des zones de texte ; « Annuler » et « Rétablir » ; enregistrement
  **automatique**. L'éditeur (front) envoie à chaque enregistrement le contenu complet de la diapositive.
- **Route** `PUT /api/masses/{mass}/slides/{slide}` (`MassSlideController::update`, `UpdateMassSlideRequest`,
  `UpdateMassSlideAction`) : droit « modifier les messes » comme les autres routes des diapositives (403 avant tout 404 et
  toute validation). Corps `{objects: [...]}` : la liste **complète** des objets, dans l'ordre d'empilement (le premier
  dessous), 50 au plus ; `[]` est permis (une diapositive vide garde le fond et le logo du masque). Réponse : la liste des
  diapositives, comme les autres routes.
- **Validation** : des zones de texte (`type` `text` ; images et formes depuis KAN-127, voir leur section), toutes leurs clés
  obligatoires, une autre clé ignorée : `id` (64 caractères au plus, lettres, chiffres, `-` et `_`, unique dans la
  diapositive), `x` et `y` (0 au moins), `width` et `height` (1 au moins), la zone tenant dans la diapositive
  (`SlideTemplate::fits`, contrôlé une fois le reste valide), `text` (20 000 caractères au plus, comme le texte d'un élément
  d'une messe), `font` (les deux polices de la charte), `size` (entier de 8 à 120 points), `bold`, `italic`, `uppercase`,
  `color` (`#rrggbb`), `align` (`left`, `center`, `right`), `letter_spacing` (0 à 20 points), `line_height` (0,8 à 3).
  Nombres et booléens en vrais types JSON (`numeric:strict`, `integer:strict`, `boolean:strict` : « 20 » ou « true » sont
  refusés). Un message en français par champ (« La taille du texte doit être un nombre entier de 8 à 120 points. », « Cette
  zone de texte dépasse de la diapositive. », « Deux objets de la diapositive ont le même identifiant. »…).
- **Texte gardé tel quel** : `objects.*.text` est exclu de `TrimStrings` (`bootstrap/app.php`, `trimStrings(except: …)`,
  motif à jokers) : une ligne vide en tête, un retrait ou des espaces de fin de ligne restent ; « » arrive à `null`
  (`ConvertEmptyStringsToNull`) et s'enregistre « » ; `\r\n` devient `\n`.
- **Forme enregistrée** (`SlideTemplate::normalize`) : les clés du gabarit dans son ordre, la couleur en minuscules, un nombre
  entier gardé entier (`1.0` et `1` se valent).
- **Retouchée ou non** (`UpdateMassSlideAction` : messe verrouillée et diapositives mises à jour dans une transaction, comme
  les autres actions) :
  - une diapositive générée dont la source est dans la messe est **retouchée** dès que son contenu (forme enregistrée)
    diffère de son gabarit d'aujourd'hui ; égale à ce gabarit (retouche défaite par « Annuler »), elle **n'est plus
    retouchée** et suit de nouveau la messe (le gabarit est enregistré tel que la mise à jour l'écrit) ;
  - l'empreinte (`source_hash`) ne change jamais par l'éditeur : « À mettre à jour » le reste après une nouvelle retouche,
    jusqu'à « Mettre à jour », « Garder mes retouches » ou un contenu égal au nouveau gabarit ;
  - « Retirée de la messe », elle n'a plus de gabarit : elle reste retouchée, même ramenée à son contenu d'origine (non
    retouchée, la mise à jour suivante l'effacerait) ;
  - une diapositive ajoutée à la main n'est jamais « retouchée ».
- **Limite connue** : une retouche est comptée sur le texte du moment. Si la messe change pendant que l'éditeur montre
  l'ancien texte d'une diapositive non retouchée, la retouche enregistrée ensuite remplace le nouveau texte, sans « À mettre
  à jour ». L'éditeur reçoit la liste à jour à chaque enregistrement.
- Requête Bruno `masses/slides-update` (`slides` range aussi `slideObjects`) ; `slides-refresh`, `slides-keep`,
  `slides-delete` et `slides-reset` passent en 21 à 24.
- **Vérifié** (branche `feature/kan-125-editeur-texte`) :
  - tests : `UpdateMassSlideTest` (46 : retouche enregistrée telle quelle, diapositive retouchée, les autres inchangées,
    relue à l'ouverture suivante ; ligne vide en tête, retrait et espaces gardés, texte vide, `\r\n` ; forme enregistrée ;
    zone ajoutée au-dessus des autres puis surtitre supprimé, diapositive vide ; retour au gabarit qui suit de nouveau la
    messe ; retouchée « À mettre à jour » quand sa source change ; « À mettre à jour » gardé après une nouvelle retouche puis
    levé par le nouveau gabarit ; retirée de la messe qui reste retouchée ; diapositive ajoutée jamais retouchée ; 31
    saisies refusées avec leur message, rien d'enregistré ; trois rôles ; droit retiré (403 avant 404) et invité ;
    diapositive inconnue, d'une autre messe ou supprimée, UUID mal formé, messe inconnue, UUID en majuscules ; verrou sous
    PostgreSQL), `MassAddressTest` (`objects` dans le corps commun), `MassSlidesTest` (403 du droit retiré sur les six
    routes) ; suite complète sous SQLite (1994 réussis, 19 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2013 réussis), `pint --test` ;
  - back de dev du lot 9, appels réels par un jeton de test du membre (messe de 16 diapositives) : retouche (une ligne vide
    en tête, des espaces, taille 44) enregistrée telle quelle et diapositive retouchée, puis retour au gabarit (plus
    retouchée), taille 7 refusée (422, message en français), diapositive inconnue en 404.
- **Vérifié en préprod** (après la fusion) : commit de la fusion (`2d89187`) déployé le 5 décembre 2026 à 8 h 08 UTC, sans
  migration ; à la clôture du lot (back `0a85162`), `PUT /api/masses/{uuid}/slides/{uuid}` en 401 sans jeton (route
  présente).
- **Non vérifié** : en préprod, une retouche enregistrée avec un compte.

### Ordre des diapositives (KAN-126, lot 9)

- Décisions du cadrage du lot 9 (5 décembre 2026) et du ticket : on réordonne les diapositives par glisser-déposer des
  miniatures ; on ajoute une diapositive vierge à l'endroit voulu (« Nouvelle diapositive » : sans objet, le fond et le logo
  du masque restent), on duplique et on supprime ; l'ordre choisi est celui de la projection et du PPTX ; une diapositive
  ajoutée n'est jamais écrasée par une régénération (la mise à jour d'après la messe ne la touche jamais ; « Réinitialiser
  les diapositives » l'efface toujours, décision de KAN-124). Une diapositive peut sortir de son chant.
- **Routes** (`MassSlideController`, droit « modifier les messes » comme les autres routes des diapositives, 403 avant tout
  404 et toute validation ; messe verrouillée et diapositives mises à jour dans une transaction avant d'agir). `after` est
  l'UUID de la diapositive derrière laquelle poser (`null` : au début ; clé obligatoire, même nulle ; majuscules acceptées),
  trait `ValidatesSlidePlace` :
  - `POST /api/masses/{mass}/slides` (`CreateMassSlideAction`, `CreateMassSlideRequest`) : `{after, objects}`. Les objets
    suivent les règles de l'éditeur (trait `ValidatesSlideObjects`, sorti de `UpdateMassSlideRequest`, messages inchangés) :
    `[]` pour « Nouvelle diapositive », ceux de la diapositive copiée pour « Dupliquer ». La diapositive est `added`, ses
    objets à la forme enregistrée (`SlideTemplate::normalize`). 201 : la liste et `meta.slide`, l'UUID de la nouvelle ;
  - `POST /api/masses/{mass}/slides/{slide}/move` (`MoveMassSlideAction`, `PlaceMassSlideRequest`) : `{after}` ;
  - `POST /api/masses/{mass}/slides/{slide}/restore` (`RestoreMassSlideAction`, même requête) : « Annuler » une suppression.
    La diapositive sort de la corbeille avec son contenu et ses retouches ; si elle n'y est pas, elle est simplement
    déplacée ; retirée pour de bon (la corbeille qui ne bloque plus rien se vide à l'ouverture de l'écran) : 404 ;
  - `DELETE /api/masses/{mass}/slides/{slide}` (KAN-124) vaut pour toute diapositive.
- **Refus** :
  - `after` qui n'est pas une diapositive actuelle de la messe (inconnue, en corbeille, d'une autre messe) : 422 sur `after`
    (« Les diapositives ont changé entre-temps : rechargez la page. ») ; la diapositive elle-même : « Une diapositive ne peut
    pas être placée derrière elle-même. » ; clé absente : « La place de la diapositive est obligatoire. » ; autre chose
    qu'un UUID : « La place de la diapositive est invalide. » ;
  - **300 diapositives** au plus par messe pour un ajout ou une remise (`MassSlideService::MAX_SLIDES`, 422 sur `slide` :
    « Une messe ne peut pas avoir plus de 300 diapositives. ») ; un déplacement reste possible, et celles que la messe
    produit ne sont pas bornées ;
  - remise d'une diapositive générée **non retouchée dont la source a quitté la messe** : 422 sur `slide` (« Cette
    diapositive a été retirée de la messe : elle ne peut plus être remise. »), contrôlé avant toute écriture
    (`MassSlideSync::keeps`) : la mise à jour la retirerait aussitôt. Retouchée, elle revient « Retirée de la messe ».
  Le front affiche le message de toute 422 et recharge la liste.
- **Placement** (`MassSlideService::place`) : toutes les diapositives relues, corbeille comprise (une diapositive générée
  supprimée ne doit pas revenir), celle-ci posée juste derrière `after`, puis mise à jour d'après le même programme que le
  premier `synchronize` (`MassSlideSyncDTO::$program`, sans le reconstruire) et enregistrement. **L'ordre obtenu est
  exactement celui demandé**, ce que le front montre avant la réponse. Une diapositive générée posée à la main suit encore
  le programme quand sa source vient après celle de la diapositive qui la précède parmi celles qui le suivent, et avant
  celle de la suivante (`MassSlideSync::keepsProgramOrder`) ; sinon elle est **déplacée** (`moved`) : elle reste derrière
  la diapositive qui la précède, même quand la messe change, et son texte suit toujours sa source ; remise à sa place dans
  le programme, elle le suit de nouveau. Une diapositive générée sans source est toujours déplacée. Les rangs sont
  renumérotés de 1 à n : un déplacement réécrit les diapositives dont le rang change.
- Le PPTX suit l'ordre enregistré (KAN-128).
- Requêtes Bruno `masses/slides-create` (range `addedSlideUuid`), `slides-move`, `slides-restore` ; `slides-delete` et
  `slides-reset` passent en 25 et 27.
- **Vérifié** (branche `feature/kan-126-ordre-diapositives`) :
  - tests : `MassSlideOrderTest` (27 : diapositive vierge à la place demandée, au format exact, positions 1 à n ; au début ;
    copie qui garde ses objets quand l'original suit la messe ; déplacement à l'ordre exact, gardé quand la messe change,
    texte qui suit sa source ; retour à sa place dans le programme qui le fait suivre de nouveau ; déplacement sans quitter
    l'ordre du programme ; déplacement d'une place qui n'écrit que les deux diapositives échangées (revue de la PR) ;
    « Annuler » d'une suppression (retouches gardées, diapositive ajoutée comprise) ; remise refusée
    quand la source est partie, puis 404 une fois la corbeille vidée ; remise d'une retouchée « Retirée de la messe » ;
    remise d'une diapositive présente ; sept places refusées sur les trois routes, rien de changé ; derrière elle-même ;
    cinq objets refusés ; plafond de 300 ; diapositive inconnue, d'une autre messe, en corbeille ou retirée pour de bon,
    UUID mal formé ou en majuscules ; verrou sous PostgreSQL), `MassSlidesTest` (403 du droit retiré sur les neuf routes),
    `MassAddressTest` (`after` dans le corps commun), `GenerateMassPptxTest` (PPTX dans l'ordre choisi depuis les
    miniatures), `UpdateMassSlideTest` (règles des objets, désormais partagées) ;
  - suites complètes après le rebase sur `develop` (`a431cc7`), relancées après la revue de la PR : SQLite, 2312
    réussis et 27 ignorés ; PostgreSQL (`kantica_test_lot9`), 2339 réussis ; `vendor/bin/pint --test` (824 fichiers) ;
  - appels réels (base de dev du lot 9, compte membre par jeton de test, messe de 16 diapositives) : diapositive vierge à
    la 3e place (201, `added`, `objects: []`) ; copie juste derrière l'original, mêmes objets ; dernière diapositive
    déplacée en tête puis remise à la fin ; 5e supprimée puis remise derrière sa voisine, même contenu ; place inconnue,
    derrière elle-même et place absente : 422 sur `after` avec les trois messages ; diapositive inconnue : 404 ; ordre de
    départ retrouvé après le nettoyage ;
  - l'écran du front contre ce back (section du même ticket dans `kantica-front/CLAUDE.md`), dont l'ajout depuis une
    liste vide (201 avec la liste d'une seule diapositive) et sa remise depuis la corbeille par « Rétablir ».
- **Vérifié en préprod** (après la fusion) : commit de la fusion (`d3bd3fc`) déployé le 5 décembre 2026 à 22 h 06 UTC, sans
  migration (`/version.txt` relu le 6 décembre) ; à la clôture du lot (back `0a85162`), `POST /api/masses/{uuid}/slides`,
  `POST …/slides/{uuid}/move` et `…/restore` en 401 sans jeton (routes présentes).
- **Non vérifié** : en préprod, des appels avec un compte.

### Images et formes des diapositives (KAN-127, lot 9)

- Décisions du cadrage du lot 9 (5 décembre 2026) : en plus des zones de texte, une diapositive porte des **images** (PNG ou
  JPEG de 10 Mo au plus, envoyées depuis l'éditeur avec la progression de l'envoi) et des **formes** (rectangle, ellipse,
  d'une couleur) ; tout objet se déplace, se redimensionne, change de place dans l'empilement (« Premier plan »,
  « Arrière-plan », « Avancer », « Reculer ») et se supprime. Premier temps (front seulement : la route de KAN-125
  enregistrait déjà les cadres et l'ordre), puis ce second temps. Les images sont **dans une table à part**, citées par leur
  UUID ; le fichier d'une image retirée est supprimé à la prochaine ouverture de l'écran (« Annuler » peut la remettre d'ici
  là) et avec la messe.
- **Modèle** (migration `2026_12_06_900001`) : `mass_slide_images` (`MassSlideImage`, `HasUuids` sur `uuid`) : `mass_id`
  (cascade, index), `path`, `mime` (`image/png` ou `image/jpeg`), `width` et `height` (taille **affichée** en pixels : celle
  du fichier, échangées quand l'orientation EXIF d'un JPEG le tourne d'un quart de tour), `orientation` (EXIF, 1 à 8 ; 1 pour
  un PNG ou un JPEG qui n'en porte pas), `size` (octets). Fichiers sur le disque `kantica.slide_images.disk`
  (`KANTICA_SLIDE_IMAGES_DISK`, par défaut celui des partitions : `local`, dont la racine `storage/app/private` est sur le
  volume durable de la préprod), sous `slide-images/{uuid de la messe}/` et un nom aléatoire dont l'extension vient du
  contenu (`MassSlideImageRepository`, seul à écrire sur ce disque).
- **Objets** (`ValidatesSlideObjects`, `SlideTemplate::normalize`) : `type` `text`, `image` ou `shape` ; tous ont `id`, `x`,
  `y`, `width` et `height`, aux règles de KAN-125, et tiennent dans la diapositive. Une **image** ajoute `image`, l'UUID d'une
  image **de la messe** ; une **forme** ajoute `shape` (`rectangle` ou `ellipse`, `SlideTemplate::SHAPES`) et `color`
  (`#rrggbb`). Les règles d'un type ne valent que pour lui (`exclude_unless:objects.*.type,…`, l'astérisque désignant l'objet
  en cours) : les clés d'un autre type sont ignorées, et la forme enregistrée ne garde que celles du type, dans l'ordre
  `id, type, x, y, width, height`, puis `image` (UUID en minuscules) ou `shape, color` (couleur en minuscules). Messages :
  « Un objet est une zone de texte, une image ou une forme. », « L'image de cet objet est invalide. » (pas un UUID), « La
  forme doit être un rectangle ou une ellipse. » ; ceux du cadre sont devenus communs (« La position de cet objet est
  invalide. », « Cet objet dépasse de la diapositive. »…). L'image citée est contrôlée par l'action, messe verrouillée, dans
  la transaction de l'enregistrement (`MassSlideImageService::ensureAvailable`, `UpdateMassSlideAction` et
  `CreateMassSlideAction`) : retirée, d'une autre messe ou inconnue, 422 sur `objects.{n}.image` (« Cette image n'est plus
  disponible : retirez-la de la diapositive. »). « Dupliquer » (`POST …/slides`) cite les mêmes images, sans recopier les
  fichiers.
- **Routes** (`MassSlideImageController`, droit « modifier les messes », `MassPolicy::update` avec la classe : 403 avant tout
  404) :
  - `POST /api/masses/{mass}/slide-images` (`StoreMassSlideImageAction`, `StoreMassSlideImageRequest`,
    `throttle:30,1,slide-images`) : multipart `file`, PNG ou JPEG reconnu sur le contenu (`mimes`), 10 Mo et 8000 pixels de
    côté au plus, un seul message par refus (`bail` : un texte renommé en `.png` n'a pas non plus de taille) : « Choisissez
    une image. », « L'image doit être un PNG ou un JPEG. », « L'image ne peut pas dépasser 10 Mo. », « Cette image est
    illisible : le fichier est peut-être abîmé. Choisissez-en un autre. », « … 8000 pixels de côté. ». La taille est lue
    **une seule fois**, par la dernière règle de la requête (`getimagesize`), et passée à l'action
    (`StoreMassSlideImageDTO`) : un PNG ou un JPEG coupé, reconnu par `mimes` sur son début mais sans taille lisible, reçoit
    son propre message (revue de la PR : la règle `dimensions` lui donnait celui des 8000 pixels, et l'action relisait la
    taille). **100 images par messe** au plus, posées ou non (`MassSlideImageService::MAX_IMAGES`, 422 sur `file` « Une
    messe ne peut pas avoir plus de 100 images. Les images qu'aucune diapositive n'utilise sont retirées un jour après leur
    envoi, à la prochaine ouverture des diapositives. ») : les images inutilisées comptent, la limite bornant ce que la messe
    garde sur le disque (sinon des envois jamais posés y échapperaient), et le message dit quand elles libèrent leur place
    (revue de la PR). Ni l'envoi ni aucune route ne les retirent plus tôt : « Annuler », dans un éditeur ouvert, doit
    pouvoir remettre une image retirée de sa diapositive. Le
    fichier est rangé **avant** la transaction (son écriture ne tient pas le verrou de la messe), la ligne créée messe
    verrouillée ; si elle n'est pas écrite (limite atteinte, messe supprimée, erreur), le fichier est retiré. 201,
    `MassSlideImageResource` : `{uuid, mime, width, height, size}`. L'image n'est posée sur aucune diapositive : l'éditeur
    l'ajoute ensuite à ses objets (`PUT …/slides/{slide}`) ;
  - `GET /api/masses/{mass}/slide-images/{image}` (`OpenMassSlideImageAction`, `{image}` est l'UUID, `whereUuid`, majuscules
    acceptées) : le fichier tel qu'envoyé, `inline`, sous le type relevé à l'envoi, avec `X-Content-Type-Options: nosniff` et
    `Cache-Control: private, max-age=31536000, immutable` (le contenu d'un UUID ne change jamais). Image inconnue, d'une autre
    messe, retirée, ou fichier disparu du disque : 404. Lu avec le jeton (le front en fait un `Blob`), sans adresse signée :
    l'image ne se montre que dans l'application.
- **Nettoyage** : à l'ouverture de l'écran (`GET …/slides`, `ShowMassSlidesAction`, dans la transaction de la mise à jour),
  après la corbeille qui ne bloque plus rien, les images qu'aucune diapositive ne cite, **corbeille comprise** (« Annuler »
  remet une diapositive supprimée avec ses images), envoyées depuis plus de **24 heures** (`UNUSED_GRACE_HOURS` : celle
  qu'on vient d'envoyer n'est pas encore posée, et son enregistrement peut attendre le retour du réseau ; 10 minutes avant la
  revue de la PR, trop court quand un autre membre ouvre l'écran entre-temps), sont retirées : leurs lignes, puis leurs
  fichiers une fois la transaction validée (`DB::afterCommit` ; annulée, tout reste). Une image retirée d'une diapositive
  part donc à la première ouverture de l'écran une fois ce délai passé : « Annuler » peut la remettre d'ici là. Limite
  connue (revue de la PR) : un éditeur resté ouvert plus d'un jour sans avoir enregistré l'image qu'il a envoyée (onglet en
  veille, réseau coupé) reçoit ensuite le 422 « Cette image n'est plus disponible : retirez-la de la diapositive. » si
  l'écran a été ouvert entre-temps ; l'image est alors à retirer puis à renvoyer. La suppression de la messe
  (`DeleteMassAction`) relit les chemins de ses images, messe verrouillée, et retire les fichiers une fois la suppression
  validée (les lignes partent par la cascade). Un fichier qui ne part pas est journalisé (« Images des diapositives :
  fichiers non supprimés du disque. »).
- **Orientation EXIF** (`App\Support\JpegOrientation`, sur les octets du fichier, sans l'extension exif ni GD, absents de la
  préprod pour le JPEG) : lue à l'envoi dans le premier répertoire EXIF du segment APP1 (ordre des octets `II` ou `MM`) ; le
  fichier rangé est celui envoyé, le navigateur applique l'orientation.
- **PPTX** (`GenerateMassPptxAction`, `MassSlideDeck`) : les images citées par les diapositives exportées sont relevées dans la
  transaction de la mise à jour (`MassSlideImageService::ofDeck`), leurs fichiers lus ensuite (`files`) :
  - une image est **embarquée une fois**, même posée sur plusieurs diapositives (`SlideImageDrawing`, média
    `kantica-image-{uuid}.png` ou `.jpg`) ; montrée **entière dans son cadre**, centrée, comme `object-fit: contain` à l'écran
    (échelle : le plus petit des rapports largeur et hauteur du cadre sur celles de l'image) ;
  - un JPEG tourné est embarqué avec son orientation remise à 1 (`JpegOrientation::reset`, deux octets changés : selon sa
    version, PowerPoint applique l'EXIF ou non) et dessiné tourné de 90, 180 ou 270 degrés (`rot`), côtés échangés pour un
    quart de tour, même centre (`SlideImageFile::rotation`). Les orientations en miroir (2, 4, 5, 7) gardent leur rotation,
    sans le miroir (limite) ;
  - fichier disparu du disque : l'image est omise et journalisée (« Images des diapositives : fichier absent du disque, image
    omise du PPTX. »), le reste part ;
  - **100 Mo d'images au plus** par PPTX (`MAX_DECK_IMAGE_BYTES`, chacune comptée une fois, la corbeille non comptée) : 422
    sur `mass` « Le PPTX dépasserait 100 Mo d'images : retirez des images des diapositives ou remplacez-les par des images
    plus légères. », contrôlé avant toute lecture et hors de la transaction (un 422 dans la transaction annulerait la mise à
    jour des diapositives). Le fichier se construit en mémoire (256 Mo pour PHP) : la présentation, en cycle de références,
    est libérée (`gc_collect_cycles`) avant la relecture du fichier ;
  - **mémoire** (revue de la PR) : PptMedia écrit les octets d'une image pour chacun de ses dessins, et
    `ZipArchive::addFromString` garde une copie de chaque écriture jusqu'à la fermeture de l'archive. Mesuré avant la
    correction : 229,9 Mo pour 100 Mo d'images posées une fois chacune (26 Mo sous les 256 Mo de PHP), et deux images de
    10 Mo posées sur les 16 diapositives d'une messe finissaient en erreur 500 (« Allowed memory size … exhausted »), bien
    sous le plafond. `SlideDeckZipAdapter` (archive donnée à l'écrivain par `setZipAdapter`) n'écrit une image qu'une fois,
    depuis un fichier temporaire que l'archive lit à sa fermeture (`ZipArchive::addFile`, hors de la mémoire de PHP) ; les
    autres entrées passent par `addFromString`. Ses fichiers temporaires sont retirés à la fermeture, ou à la destruction de
    l'archive si l'écriture s'arrête avant (rien n'est alors écrit). Après la correction : 138,8 Mo au pire cas du plafond,
    52 Mo pour les deux images sur 16 diapositives. Limite connue : une erreur fatale de PHP (mémoire épuisée) saute le
    `finally` de l'action, et son fichier temporaire du PPTX reste dans `/tmp` (constaté pendant les mesures d'avant la
    correction) ;
  - une forme devient une forme automatique (`rect` ou `ellipse`) à sa place, remplie de sa couleur, sans contour ;
    l'empilement est celui des objets.
- Requêtes Bruno `masses/slides-images-upload` (fichier `masses/image-diapositive.png` de la collection, range
  `slideImageUuid`) et `slides-images-show` ; `slides`, `slides-update`, `slides-create` et `pptx` documentent les images et
  les formes.
- **Vérifié** (branche `feature/kan-127-images-formes`) :
  - tests : `MassSlideImagesTest` (40 : PNG rangé puis relu avec ses en-têtes ; JPEG tourné d'un quart de tour (taille
    affichée échangée), sans orientation ou d'un demi-tour (taille du fichier) ; neuf fichiers refusés avec un seul message,
    dont un texte nommé `.png`, un PDF, un GIF, plus de 10 Mo, plus de 8000 pixels, un PNG et un JPEG abîmés (revue de la
    PR ; ces deux cas recevaient le message des 8000 pixels) ; 10 Mo et 8000 pixels de côté acceptés ; 100 images, dont les
    images inutilisées, refusées encore après un jour sans ouverture, puis place libérée par l'ouverture des diapositives
    (revue de la PR) ; 30 envois par minute ; droits et 404 ; lecture
    par sa seule messe ; objets image et forme enregistrés à la forme enregistrée, clés d'un autre type ignorées ; diapositive
    ajoutée avec image et forme ; image d'une autre messe ou inconnue refusée ; dix objets invalides ; nettoyage à
    l'ouverture après 24 heures, et sa borne (gardée à 24 heures tout juste, retirée une seconde après), images citées ou en
    corbeille gardées ; image que seule citait une diapositive en corbeille, retirée à l'ouverture qui vide la corbeille
    (revue de la PR ; le test échoue si les images sont purgées avant la corbeille) ; suppression de la messe ; fichiers retirés
    seulement à la validation ; verrous sous PostgreSQL), `GenerateMassPptxTest` (7 de plus : image centrée dans son cadre,
    média, relation et type ; image de deux diapositives embarquée une fois ; JPEG tourné, embarqué remis droit ; fichier
    disparu omis et journalisé ; formes, couleurs, sans contour, empilement ; garde des 100 Mo ; image de 8 Mo posée sur
    toutes les diapositives tenue une fois en mémoire, moins de 24 Mo de pic, 58 Mo sans `SlideDeckZipAdapter`),
    `SlideDeckZipAdapterTest` (4 : image écrite pour chaque dessin ajoutée une fois avec ses octets, fichier temporaire retiré
    à la fermeture, archive jamais fermée sans rien écrire ni laisser, entrée sans compression), `JpegOrientationTest` (14),
    `UpdateMassSlideTest`, `MassSlideOrderTest`, `MassAddressTest` et `MassSlidesTest` (messages, routes et 403 des
    images) ;
  - suites complètes : SQLite (2365 réussis, 28 ignorés : verrous de PostgreSQL) ; PostgreSQL (`kantica_test_lot9`, 2392
    réussis ; le test des verrous des images, qui lisait mal ses requêtes, corrigé puis rejoué avec son fichier : 34
    réussis) ; `vendor/bin/pint --test` (839 fichiers) ; après la seconde revue (mémoire du PPTX, corbeille vidée) :
    SQLite 2372 réussis (28 ignorés), PostgreSQL 2400 réussis, `pint --test` (841 fichiers) ; après la troisième (taille lue
    à la validation, images inutilisées) : SQLite 2376 réussis (28 ignorés), PostgreSQL 2404 réussis, `pint --test` (842
    fichiers) ;
  - back de dev du lot 9 (migration jouée), appels réels par un jeton de test du membre (messe de 16 diapositives) : PNG de
    la collection envoyé (201, 320 × 180) ; JPEG de 4 × 2 pixels à l'orientation 6 (201, 2 × 4) ; texte nommé `.png` refusé
    (422, message en français) ; image relue par un UUID en majuscules (200, type, `immutable`, `nosniff`, mêmes octets),
    inconnue en 404 ; deux images et une ellipse posées sur la 1re diapositive (retouchée, clés d'un autre type écartées,
    UUID et couleur en minuscules), image inconnue refusée (422) ; PPTX : les deux médias, leurs types, le JPEG tourné d'un
    quart de tour et embarqué remis droit, l'ellipse et sa couleur ; retour au gabarit (plus retouchée) ; images vieillies de
    11 minutes en base, puis ouverture de l'écran : lignes et fichiers retirés du disque, images en 404 ;
  - mémoire du PPTX (revue de la PR), back de dev du lot 9 (`php -S`, 256 Mo comme PHP-FPM en préprod, sans tampon de
    sortie dans les deux cas) : messe d'essai dupliquée de celle du lot, puis supprimée avec ses images. Dix images
    incompressibles (cinq PNG de 10,4 Mo, cinq JPEG de 10,3 Mo à l'orientation 6), 103 758 414 octets, 99 % du plafond,
    posées sur une diapositive : PPTX de 101,8 Mo, 200 en 5,3 s ; pic de la requête (noyau HTTP de l'application, réponse
    envoyée) 229,9 Mo avant la correction, dont 100 Mo de copies pendant l'écriture, et 138,8 Mo après. Deux PNG de 10,4 Mo
    sur les 16 diapositives : 500 avant la correction, 200 en 0,9 s après (52 Mo de pic). Aucun fichier temporaire ne reste ;
  - taille lue à la validation (troisième revue), back de dev du lot 9 par le jeton de test du membre : PNG coupé à 20 octets
    refusé (422 « Cette image est illisible : le fichier est peut-être abîmé. Choisissez-en un autre. »), PNG de 8001 pixels
    de large refusé (message des 8000 pixels), PNG de 8000 × 3 envoyé (201, 8000 × 3).
- **Vérifié en préprod** (7 décembre 2026, après la fusion) : `/version.txt` = `0a85162`, CI de `develop` verte, déploiement
  Railway réussi ; migration `2026_12_06_900001_create_mass_slide_images_table` jouée au démarrage à 12 h 45 UTC (journal du
  déploiement) ; `POST /api/masses/{uuid}/slide-images` et `GET …/slide-images/{uuid}` en 401 sans jeton (routes
  présentes), un `PATCH` à la première adresse en 405, un UUID d'image mal formé en 404.
- **Non vérifié** : PowerPoint (l'accès n'a pas pu être demandé pendant le lot) ; en préprod, un envoi d'image avec un compte
  et le volume durable des images.

### Programme et PPTX d'une messe (KAN-5, KAN-19)

- Les deux tickets sont livrés ensemble (cadrage du 30 novembre 2026) : ils partagent l'écran « Programme » et le même moteur.
  `BuildMassProgramAction` assemble le programme (`MassProgramDTO`, par `App\Support\MassProgramBuilder`, que le programme
  public de KAN-11 reprend sur la messe lue par son jeton) : les parties dans l'ordre liturgique, numérotées de 1 à 7,
  puis, pour chaque cantique, ses sections **cochées** dans l'ordre de chant (un refrain répété revient autant de fois). La
  prévisualisation et le PPTX partent de ce même programme : l'aperçu correspond toujours au fichier. Lecture seule, ouverte
  aux trois rôles (`MassPolicy::view` sur la route, 403 avant tout 404), nombre de requêtes constant
  (`MassRepository::findForProgram`, la composition sans les thèmes).
- `GET /api/masses/{mass}/program` (`MassProgramResource`) : la messe (`id`, `date`, `liturgical_name`, `prayer_cycle`,
  `liturgical_season`, `share_token` de KAN-11), `parts[]` (`id`, `number`, `name`, `song` : `{id, title}` ou `null`, `summary` de
  KAN-17, `slides_count`) et `slides[]` (`part_id`, `label`, `lines`, `font_size`). Une partie sans cantique, ou dont aucune section
  n'est cochée, a `slides_count` à 0 : « partie ignorée » par le PPTX, sans erreur.
- Surtitre d'une diapositive : « Partie · Section » (« Entrée · Refrain », « Entrée · Couplet 2 » avec le numéro de la pastille
  de la fiche, `VerseNumbering` ; « Entrée · Pont ») ; pour un cantique d'une seule section (« Texte complet »), le nom de la
  partie seul (« Kyrie »). Mis en capitales sur la diapositive. Pas de diapositive de titre : sur la maquette, la 1re
  diapositive est « ENTRÉE · REFRAIN » (décision du cadrage).
- Découpage des paroles (`App\Support\SlideLyrics`, décision du cadrage « réduire puis couper ») : 50 pt (taille de la
  maquette) jusqu'à 4 lignes, puis 44, 40, 36 et 32 pt jusqu'à 8 lignes (la plus grande taille qui tient) ; au-delà, la
  section continue sur d'autres diapositives avec le même surtitre, coupée de préférence entre deux strophes (ligne vide).
  Toutes les diapositives d'une section gardent la même taille. Une ligne trop longue compte pour plusieurs (estimation :
  largeur moyenne d'un caractère de Cormorant Garamond, 0,42 de la taille) ; un paragraphe saisi sans retour à la ligne est
  coupé entre deux mots, la largeur comptée en caractères (et non en octets, qui coupaient trop tôt les paroles accentuées,
  revue de la PR). Lignes nettoyées : espaces autour retirés, lignes vides consécutives réduites à une. Une section sans
  paroles donne une diapositive avec son seul surtitre.
- `GET /api/masses/{mass}/pptx` (`GenerateMassPptxAction`) : **depuis KAN-128, le fichier part des diapositives enregistrées**
  et non plus du programme (voir « PPTX fidèle aux diapositives (KAN-128, lot 9) ») ; le fichier, produit en mémoire (fichier temporaire
  `kantica-pptx-*` supprimé aussitôt lu ; impossible à créer ou à relire : erreur 500, jamais un PPTX vide), `Content-Type` PPTX, nommé `2026-11-29-1er-dimanche-de-l-avent.pptx` (date, puis nom
  liturgique en minuscules sans accents, l'apostrophe séparant deux mots ; la date seule sans nom). Une messe sans aucune
  diapositive donne un 422 (clé `mass`, « Aucun cantique à projeter : … ») plutôt qu'un fichier vide. Remplace l'ancienne
  ébauche `GeneratePptxAction`, qui renvoyait un chemin vers un fichier jamais écrit.
- Gabarit (`App\Support\MassSlideDeck`, relevé sur l'aperçu de la maquette 04-Previsualisation-PPTX) : bibliothèque
  `phpoffice/phppresentation` (1.2, LGPL, comme dompdf ; elle tire `phpoffice/phpspreadsheet`), format « Grand écran » de
  PowerPoint (16:9, 33,867 × 19,05 cm), fond `#172B52`, surtitre en Source Sans 3 gras 20 pt `#E7C766`, paroles en Cormorant
  Garamond blanc, interligne 1,335, logo de la CFF (`resources/images/logo-cff.png`, celui des mails) en haut à droite, langue
  `fr-FR`. Fond et logo sont posés sur le masque des diapositives, dont chacune hérite : le logo n'est embarqué qu'une fois
  (posé sur chaque diapositive, il l'était autant de fois que de diapositives : 324 Ko au lieu de 58 Ko pour 8 diapositives,
  revue de la PR) ; sans le fichier du logo, le fond seul plutôt qu'une erreur 500. Les polices ne sont **pas incluses** dans le fichier (PhpPresentation ne sait pas les embarquer) : sans Cormorant
  Garamond et Source Sans 3 (gratuites) sur l'ordinateur qui projette, PowerPoint les remplace par une police à empattements et
  une sans empattements (`pitchFamily`). Toujours vrai après le premier temps de KAN-128 ; leur inclusion en est le second.
- Requêtes Bruno `masses/program` et `masses/pptx` (entre `section-order` et `remove-song`, qui passent en 8, `update` en 9,
  `delete` en 10).
- **Vérifié** : `SlideLyricsTest` (17 tests : nettoyage, paliers de 1 à 8 lignes, ligne longue, ligne vide, découpage en parts
  égales, strophes séparées ou regroupées, taille commune, paragraphe sans retour à la ligne, paragraphe accentué, section vide),
  `MassProgramTest` (14 : programme de la maquette avec refrain répété et couplet décoché, partie sans section cochée,
  surtitres, section longue, messe vide, aucune écriture, requêtes constantes, trois rôles, 404, 403, compte en attente,
  invité), `GenerateMassPptxTest` (14 : téléchargement, diapositives identiques au programme, gabarit et masque, logo embarqué
  une fois, section longue, messe sans diapositive, nom du fichier, fichier temporaire supprimé, droits) ; suite complète sous SQLite et PostgreSQL,
  `pint --test`. Sur la base de dev : PPTX d'une messe de démonstration ouvert par l'aperçu de macOS (Quick Look) pour
  chaque type de diapositive (refrain de 4 lignes, couplet de 7 lignes, texte long), polices remplacées faute d'être installées
  sur le poste. **Non vérifié** : l'ouverture dans PowerPoint, Keynote ou Google Slides avec les vraies polices, la préprod
  Railway.

### Présences (KAN-12)

- Saisie des présences d'un événement (US-11) : `ListEventAttendancesAction` (`GET /api/events/{event}/attendances`) et
  `RecordAttendancesAction` (`PUT /api/events/{event}/attendances`, `{ present_member_ids: number[] }`). Étendue par KAN-121
  (en-tête, inscrits, surnom, externes) : voir « Saisie des présences sur le tableau des inscrits ». Les deux
  réponses ont le même format (`EventAttendanceResource`) : `data.event` (`id`, `name`, `date_start`), `present_count`,
  `total_count` (« 5 / 9 présents ») et `members` (`id`, `last_name`, `first_name`, `voice_group`, `voice`, `present`).
- Accès : **Secrétaire et Admin** (`EventPolicy::manageAttendances`, appelée avec la classe sur la route : 403 avant tout
  404 ; `RecordAttendancesRequest` le vérifie aussi). `{event}` est limité à 18 chiffres (`where`, comme `{song}`) : un
  identifiant non numérique ou trop grand donne un 404.
- Modèle : la table `event_checks` du MCD (`EventCheck`) porte la présence, sans nouvelle table. La migration
  `2026_11_28_000000` ajoute l'unicité (`event_id`, `user_id`), après avoir réduit les doublons éventuels à la première
  ligne. `date_in` est l'heure de la première coche, `date_out` reste nul, et une présence maintenue n'est jamais
  réécrite.
- Lecture : tous les membres **actifs et les comptes en attente** (`MemberRepository::allAttendees()`, réponse « oui » du
  ticket : la maquette en montre un), sans le compte administrateur originel, triés comme la liste des membres
  (`MemberSortKey`, partagé avec `ListMembersAction`). `present_count` ne compte que les membres listés, pour ne jamais
  dépasser `total_count`.
- Enregistrement : le front envoie la liste complète des présents. Synchronisation dans une transaction : présences
  manquantes ajoutées, présences décochées supprimées. Idempotente, `[]` décoche tout. Le verrou (ligne de l'événement,
  `findForUpdate`) est pris **avant** de lire les présences : deux saisies simultanées passent l'une après l'autre. SQLite
  l'ignore : `EventAttendancesTest` vérifie la requête `FOR UPDATE` quand la suite tourne sous PostgreSQL (CI).
- Seuls les membres de la liste (actifs et en attente) sont concernés : un identifiant inconnu ou de l'administrateur
  originel donne un 422 sur `present_member_ids` et rien n'est écrit ; une présence d'un compte hors liste n'est jamais
  supprimée. Un identifiant en double donne un 422 (`distinct`), 1000 identifiants au plus. Chaque enregistrement réussi
  pose `events.attendances_recorded_at` (voir « Choix et création des événements »).
- `CheckInMemberAction` (`POST /api/events/{event}/check-in`) refuse maintenant toute présence existante, sortie
  enregistrée ou non : avec la contrainte d'unicité, un second pointage après `date_out` donnerait une erreur 500. Il
  prend le même verrou que la saisie (`findForUpdate`, dans une transaction, avant de chercher le doublon) et convertit
  une violation d'unicité en 422 ; `addAttendances` écrit en `insertOrIgnore`. **Toute écriture dans `event_checks` doit
  prendre ce verrou** : sinon une course avec la saisie donnerait une erreur 500.
- Points du ticket tranchés (réponses du ticket) : comptes en attente dans la liste, saisie corrigeable à tout moment (le
  `PUT` est idempotent), saisie réservée à la Secrétaire et à l'Admin pour l'instant. Restent ouverts : pointage par le
  membre lui-même (non pour l'instant), absences excusées (non).
- Hors périmètre : `POST /api/events/{event}/check-in` n'a aucun contrôle de rôle (le pointage par le membre lui-même est
  un point ouvert du ticket).
- Requêtes Bruno `events/attendances-get` et `events/attendances-put`.
- **Vérifié** : `EventAttendancesTest` (37 tests : lecture, tri, comptes en attente listés et acceptés, compte originel
  refusé, droits, 403 avant 404, identifiants invalides, première saisie, correction, idempotence, liste vide, présence
  écrite entre la lecture et l'écriture, contrainte d'unicité, migration des doublons) et `CheckInMemberTest` (4 tests :
  doublon, pointage après une sortie, verrou pris dans une transaction avant le doublon, course convertie en 422).
  **Non vérifié** : PostgreSQL (verrou `FOR UPDATE`, migrations), laissé à la CI ; appels réels sur le back de dev.

### Choix et création des événements (KAN-12, ajout du 28/11)

> **Depuis KAN-117** (voir « Répétitions et événements : types, lieux, statuts, liste et fiche ») : `type` et `location`
> sont remplacés par `event_type_id` et `place_id` (tables `event_types` et `places`), l'enum `EventType` par le modèle
> `EventType` (codes dans `EventTypeCode`), `{event}` est l'UUID, la création renvoie la fiche ; `need_payment` et
> `payment_amount` ne se saisissent plus (cotisations : KAN-120). Le reste de cette section décrit KAN-12 tel qu'il a été
> livré.

- Modèle : `events` gagne `type` (`EventType` : `repetition`, `messe`, `concert`, `autre` ; défaut `autre` pour les lignes
  existantes), `location` (255, facultatif) et `attendances_recorded_at`, avec un index `(type, date_start)`. La
  migration `2026_11_28_100000` marque aussi « saisis » les événements qui ont déjà des présences (date de la dernière
  présence écrite). `attendances_recorded_at` n'est pas modifiable en masse : seule `RecordAttendancesAction` le pose, à
  chaque enregistrement, **même à 0 présent**. C'est ce champ, et non le nombre de présences, qui fait passer un
  événement en « Déjà saisis ». `EventFactory` (états `ofType`, `startingAt`, `recorded`) sert aux tests.
- Fuseau : `app.timezone` reste en UTC (les dates déjà en base sont en UTC : le changer les décalerait toutes). « Le jour
  de l'événement » se lit dans `config('kantica.timezone')` (variable `KANTICA_TIMEZONE`, défaut `Indian/Antananarivo`,
  UTC+3), via `App\Support\ChoirTime`. Une date **sans décalage** envoyée à `POST /api/events` se lit dans ce fuseau
  (« 2026-12-05 17:00 » est enregistrée 14 h UTC) ; avec un décalage (`+03:00`, `Z`) il est respecté. Les réponses
  restent en UTC (ISO 8601, `+00:00`) : le front convertit à l'affichage.
- Règle du jour J : `GET` et `PUT /api/events/{event}/attendances` répondent 422 (clé `event`, « Les présences se
  saisissent à partir du jour de l'événement. ») si `date_start` est après la fin de la journée en cours dans le fuseau
  de la chorale (`EnsureAttendancesOpenAction`). Les événements passés restent saisissables et corrigeables ; le 403 et
  le 404 passent avant.
- Création : `POST /api/events` (`CreateEventAction`) : `type`, `name` et `date_start` requis ; `location`, `date_end`,
  `need_payment` et `payment_amount` facultatifs. **Secrétaire et Admin** (`EventPolicy::create`, `->can('create',
  Event::class)` sur la route, contrôlée aussi par `CreateEventRequest`), à confirmer avec la présidente. Avant, la route
  n'avait aucun contrôle de rôle (tout compte connecté créait un événement) et la Policy citait un rôle « responsable »
  absent de `RoleName`. `update` et `manageRegistrations` le citent encore (aucune route : non touchées).
  `EventResource` renvoie `type` et `location`.
- Aperçu : `GET /api/events/attendance-overview?type=&page=` (`ListAttendanceOverviewAction`, Secrétaire et Admin,
  déclarée **avant** `GET /{event}`, qui n'a pas de contrainte numérique). `data` : `to_record` (sans saisie, jusqu'à la
  fin de la journée en cours, du plus récent au plus ancien), `upcoming` (sans saisie, après aujourd'hui, du plus proche,
  **10 au plus**), `recorded` (saisie posée, du plus récent, **20 par page**, `page` bornée comme les autres listes). Les
  trois groupes forment une partition : un événement saisi est toujours dans `recorded`, même daté du futur. Chaque
  élément : `id`, `name`, `type`, `date_start`, `location` ; `recorded` ajoute `present_count` (présences des membres de
  la liste de saisie seulement) et `total` (effectif de la liste). `meta` : `counts` (`to_record`, `upcoming`,
  `recorded`, les **totaux** de chaque groupe : `upcoming` peut dépasser les 10 lignes affichées), `page`, `per_page`,
  `last_page`. `?type=` filtre les trois groupes et les décomptes ; sans lui, tous les types. Cinq requêtes quel que soit
  le nombre d'événements (testé).
- Démonstration : `php artisan db:seed --class=EventReferenceSeeder` (8 événements aux dates relatives à aujourd'hui : 2
  saisis avec des présences, 3 à saisir dont un du jour, 3 à venir). À la main, jamais par `app:deploy` ; relancé, il ne
  crée que les intitulés absents.
- Requêtes Bruno `events/create` et `events/attendance-overview`.
- À confirmer avec la présidente : qui crée les événements (Secrétaire et Admin pour l'instant) ; `total` de « 8 / 9
  présents » = effectif actuel et non celui de la date de l'événement. Modification et suppression d'un événement : pas
  maquettées, aucune route.
- **Vérifié** : `CreateEventTest` (25 tests), `AttendanceOverviewTest` (21 : groupes, tri, bornes du jour à la seconde,
  décomptes, filtre, plafond de 10, pagination, nombre de requêtes constant, droits), `AttendanceDayRuleTest` (15 : règle
  du jour J dans le fuseau de la chorale, `attendances_recorded_at`), `EventColumnsMigrationTest` (2),
  `EventReferenceSeederTest` (5) et `ListPageTest` (cinq routes), suite complète sous SQLite (837 réussis, 1 ignoré).
  **Non vérifié** : PostgreSQL (migration, requêtes de l'aperçu), laissé à la CI ; appels réels sur le back de dev.

### Historique de présence (KAN-22)

- Historique du membre connecté (US-12) : `GET /api/me/attendances?page=` (`AttendanceHistoryController`,
  `GetOwnAttendanceHistoryAction`, `ListOwnAttendanceHistoryRequest`). **Aucun identifiant de membre dans l'adresse** :
  c'est toujours celui du jeton (« je ne vois que mon propre historique »). Tout compte validé (groupe `account.active`) :
  403 `ACCOUNT_PENDING_VALIDATION` pour un compte en attente, 401 sans jeton.
- Événements listés : ceux dont les présences ont été **saisies** (`attendances_recorded_at`), sinon « Absent » ne voudrait
  rien dire, du plus récent au plus ancien (`date_start` puis `id`), jusqu'à la fin du jour de la chorale. **Début : la
  première présence du membre** (décision du cadrage, 1er décembre 2026) : les événements d'avant ne comptent pas comme
  des absences (arrivée dans la chorale, comptes importés après coup) ; un membre sans présence a un historique vide.
  Cette première présence est prise parmi les événements **saisis** (`firstPresenceDate`) : un pointage sur un événement
  non saisi, absent de l'historique, n'en fixe pas le début (revue de la PR).
  Chaque ligne (`AttendanceHistoryItemResource`) : `id`, `name`, `type`, `date_start` (UTC), `present` (`withExists`
  sur `checks`). 20 par page (`ValidatesPage`, route ajoutée à `ListPageTest`).
- `meta` en plus de la pagination : `summary` (`present` sur `events`, les 10 derniers événements de l'historique, moins
  s'il en a moins : « 8/10 », le même sur chaque page, tous types d'événements) et `presences_since` (`since` :
  `2023-01-01`, `total` : les présences **aux répétitions** depuis cette date, **le même compte que le Top 7** depuis
  KAN-122 : « 149 répétitions depuis janvier 2023 » ; `EventRepository::countRehearsalPresences`). Ce total compte toutes
  les présences aux répétitions de la période, comme le Top 7 : un pointage sur un événement non saisi y entre même s'il
  n'est pas dans la liste (choix assumé, testé). La liste, elle, garde tous les événements saisis, avec leur `type`. Nombre de requêtes constant (testé) ; le résumé
  ne lit que l'identifiant et `present` des 10 derniers.
- Requête Bruno `me/attendances`.
- **Vérifié** : `OwnAttendanceHistoryTest` (15 tests : événements saisis depuis la première présence, pointage sur un
  événement non saisi ignoré pour le début mais compté dans le total, ordre, champs, fin du
  jour de la chorale, historique vide, seul l'historique du compte connecté, résumé sur 10 et sur moins, total égal au
  classement, pagination par 20 et résumé identique sur chaque page, page invalide, requêtes constantes, droits),
  `ListPageTest`, suite complète sous SQLite (1206 réussis, 4 ignorés) et sous PostgreSQL (1210 réussis), `pint --test`.
  Appel réel sur la base de dev (compte admin : 29 événements, résumé 5/10, 15 présences depuis 2023).

### Classements (KAN-3)

- Top 7 de la présence (US-13) : `GET /api/rankings/attendance` (`RankingController`, `GetAttendanceRankingAction`). Les
  présences de chaque membre (`event_checks`) aux événements datés du **1er janvier 2023 à minuit, heure de la chorale**
  (`config('kantica.rankings_since')`, lu par `ChoirTime::startOfDay`) jusqu'à la fin du jour en cours
  (`ChoirTime::endOfToday`), **aux répétitions seulement** depuis KAN-122 (lot 8, « Présence aux répétitions · Top 7 ») :
  les messes, concerts et autres événements n'y entrent pas (`events.type = repetition`). Calcul à la volée, sans cache :
  une saisie est prise en compte au prochain appel.
- Membres classés : ceux de la liste de saisie des présences (actifs et en attente, sans le compte administrateur
  originel, `MemberRepository::attendeeIdsQuery`), comme « 5 / 9 présents ». Un membre sans présence n'a pas de ligne : le
  classement peut avoir moins de 7 rangs, ou aucun.
- **Égalités** (décision du cadrage, 1er décembre 2026) : total décroissant, puis ordre alphabétique du nom puis du
  prénom, sans casse ni accents (`MemberSortKey`, celui de la liste des membres). Rangs 1 à 7, **sans ex-aequo** : le
  podium garde ses trois marches. Le tri et la coupe se font en PHP (`BuildRankingAction`), parce que SQLite et PostgreSQL
  ne trient pas les accents de la même façon : `RankingRepository::attendanceTotals` agrège en SQL (un total par membre),
  puis seuls les candidats (total au moins égal à celui du 7e) sont lus avec leurs prénoms. Trois requêtes quel que soit le
  nombre de membres (testé).
- Réponse (`RankingResource`, format commun aux classements, pour le podium du front) : `data[]` = `rank`, `id`,
  `first_name` (prénoms rejoints, comme la fiche), `last_name`, `initials` (`App\Support\Initials`, même règle que
  `getInitials` du front : « VR », accents gardés), `total` ; `meta.since` (`2023-01-01`) et `meta.limit` (7).
- Accès : porte `view-rankings` (`RankingPolicy::view`, déclarée dans `AppServiceProvider` : aucun modèle ne porte les
  classements) sur tout le groupe `/api/rankings` : les trois rôles ; 403 pour un compte sans rôle, 403
  `ACCOUNT_PENDING_VALIDATION` pour un compte en attente, 401 sans jeton.
- Points du ticket : la date de départ est le 1er janvier 2023 (sous-titre de la maquette) ; les présences antérieures à
  Kantica ne sont pas importées (aucun import prévu) : seules comptent celles saisies dans l'application.
- Requête Bruno `rankings/attendance`.
- **Top 3 de l'animation** (KAN-26, US-14) : voir « Animateurs d'une messe et Top 3 de l'animation (KAN-26) ».
- **Vérifié** : `AttendanceRankingTest` (17 tests : ordre et limite de 7, champs, initiales accentuées et nom manquant,
  classement vide ou court, égalités sans casse ni accents, égalité sur la 7e place, bornes de la période à la seconde
  (1er janvier 2023 et fin du jour à Antananarivo), répétitions seulement (KAN-122), nouvelle saisie prise en compte, membres de la liste de
  saisie seulement, nombre de requêtes constant, droits des trois rôles, sans rôle, en attente, invité), sous SQLite et
  sous PostgreSQL (base `kantica_test_lot4`), `pint --test`.

### Classement sur les répétitions (KAN-122, lot 8)

- Décision du cadrage du lot 8 (5 décembre 2026) : le Top 7 ne compte plus que les **répétitions** (« Présence aux
  répétitions · Top 7 »), toujours depuis le 1er janvier 2023 ; le Top 3 de l'animation ne change pas ; l'historique
  personnel garde tous les événements saisis, avec leur `type`.
- `RankingRepository::attendanceTotals` et `EventRepository::countRehearsalPresences` (total `presences_since` de
  l'historique, ancien `countPresences`) filtrent `events.type = repetition` : le total de l'historique reste égal au
  Top 7. Le résumé « 8/10 » et la liste de l'historique gardent tous les types. Réponses au même format qu'avant.
- Le type « Répétition » est la valeur `repetition` de l'enum `EventType` ; KAN-117 fait des types une table et garde ce
  code pour le classement : depuis, le filtre est `event_types.code = repetition` (jointure sur `event_types`), quel que
  soit le nom donné au type.
- **Vérifié** : `AttendanceRankingTest::test_only_rehearsals_count` (présences à une répétition, une messe, un concert et
  un autre événement : total 1 ; un membre présent seulement hors des répétitions n'a pas de ligne),
  `OwnAttendanceHistoryTest::test_the_total_counts_only_rehearsals_while_the_list_keeps_every_event` (liste de trois
  types, résumé 3/3, total 1, égal au Top 7), suite complète sous SQLite (1908 réussis, 17 ignorés) et sous PostgreSQL
  (1925 réussis), `pint --test`. Appel réel sur la base de dev (données de démonstration) : Top 7 de 15 et 14
  présences aux répétitions (30 et 29 tous types), « 5 répétitions depuis janvier 2023 » pour le compte admin.
- **Déployé en préprod** le 5 décembre 2026 (workflow « Deploy » vert, `/version.txt` = `c495814`). **Non vérifié** : le
  Top 7 lui-même en préprod (aucun compte de préprod utilisé).

### Répétitions et événements : types, lieux, statuts, liste et fiche (KAN-117, KAN-118, lot 8)

- Décisions du cadrage du lot 8 (5 décembre 2026) :
  - **types** en table, réglés avec le droit « gérer les événements » (« Réglages des événements ») : nom, couleur, masqué,
    ordre ; un type ne se supprime pas, il se masque ; types de départ Répétition, Messe, Concert, Récollection et
    Événement particulier (l'ancien « Autre ») ; la Répétition ne se masque pas (le Top 7 la compte, KAN-122) ;
  - **lieux** en table : nom unique, adresse et coordonnées GPS facultatives ; les lieux saisis sont repris ; « Voir sur la
    carte » est calculé par le front (coordonnées, sinon adresse) ; un lieu se crée aussi depuis le formulaire d'un
    événement, et ne se supprime que s'il ne sert à aucun événement ;
  - **statut** calculé (À venir, En cours, Terminé), sauf « Annulé », posé à la main et réversible ; « fermé, actif, en
    prévision » du besoin désignent l'ouverture des inscriptions (KAN-119) ;
  - **responsable** : un membre, facultatif, le créateur par défaut ; il verra les inscrits et l'historique (KAN-119,
    KAN-123) mais ne modifie l'événement qu'avec le droit ;
  - **suppression** seulement sans présence, inscription ni paiement, sinon « Annuler l'événement » ; aucun lien avec une
    messe ; un événement est désigné par un **UUID**, types et lieux gardent leur numéro ;
  - KAN-118 : onglet « Répétitions et événements », liste « À venir » (en cours d'abord) et « Passés », filtre par type, 20
    par page ; fiche pour tout membre (type, dates, lieu, responsable, statut, nombre d'inscrits, sa propre présence), et
    actions selon les droits.
- **Modèle** :
  - `event_types` (`EventType`, migration `2026_12_05_100001`) : `name` (50), `color` (`#rrggbb`, rangée en minuscules),
    `position`, `hidden`, `code` (`EventTypeCode` : `repetition`, `messe`, `concert`, `recollection`, `autre` ; null pour
    un type ajouté ; unique). La migration crée les cinq types de départ (bleu `#3a6fc9`, vert `#2e7d5b`, ocre `#8a5a00`,
    violet `#6b3fa0`, ardoise `#5f6675`). Le code est la clé stable : le Top 7 compte `code = repetition`, la fabrique et
    les jeux de données retrouvent les types par leur code (`EventTypeRepository::idForCode`). Pas d'index unique sur le
    nom : la liste entière est écrite sous verrou, et deux noms s'échangent d'un seul envoi ;
  - `places` (`Place`, migration `2026_12_05_100002`) : `name` (100, index unique `places_name_unique`), `address` (255),
    `latitude` et `longitude` (`decimal(9,6)`, lues en nombres, `float`) ;
  - `events` (migration `2026_12_05_100003`) : `uuid` (unique), `event_type_id` (obligatoire ; index
    `(event_type_id, date_start)` à la place de `(type, date_start)`), `place_id`, `manager_id` (`nullOnDelete`),
    `cancelled_at` ; `type` et `location` sont retirés. Chaque événement existant reçoit un UUID et le type de son code
    (`autre` pour une valeur inconnue) ; son lieu saisi devient une entrée de la liste (espaces retirés, 100 caractères au
    plus ; les formes qui ne diffèrent que par la casse ou les accents font un seul lieu, sous la première rencontrée ; un
    lieu déjà dans la liste est repris). Son `down()` rend `type` (le code, `autre` pour un type ajouté) et `location` (le
    nom du lieu) ; types et lieux restent ;
  - `Event` : `HasUuids` (`uniqueIds()` = `['uuid']`), relations `type`, `place`, `manager` ; un événement créé sans type
    devient un « Événement particulier » (`booted`), comme l'ancien défaut de la colonne ; `cancelled_at`, comme
    `attendances_recorded_at`, n'est pas modifiable en masse. **Une insertion hors du modèle doit fournir `uuid` et
    `event_type_id`.** L'enum `App\Enums\EventType` disparaît : `EventTypeCode` porte les codes, `App\Models\EventType` est
    le modèle.
- **Statut** (`Event::status`, `EventStatus` : `upcoming`, `ongoing`, `finished`, `cancelled`) : annulé si `cancelled_at` ;
  à venir avant le début ; terminé après la fin (`date_end`, ou sans elle la fin du jour de l'événement à l'heure de la
  chorale, `Event::endsAt`) ; en cours entre les deux.
- **Routes des événements** (`EventPolicy` et droits de KAN-114, contrôlés sur la route avec la classe : 403 avant tout 404) :
  - `GET /api/events?period=upcoming|past&type=&page=` (`ListEventsAction`, `ListEventsRequest`, trois rôles) : « À venir »
    (par défaut) = les événements sans fin qui commencent à partir du jour de la chorale, et ceux dont la fin n'est pas
    passée, par date de début puis identifiant (les événements en cours viennent donc d'abord) ; « Passés » = les autres,
    du plus récent. Un événement annulé reste dans sa période. `type` : identifiant d'un type, masqué compris ; 20 par page
    (`ValidatesPage`, `ListPageTest` : neuf routes) ; les liens des pages gardent la période et le type. Chaque ligne
    (`EventResource`) : `id`, `uuid`, `name`, `type` (`{id, name, color, code, hidden}`), `date_start`, `date_end` (UTC),
    `place` (`{id, name, address, latitude, longitude}` ou null), `status`, `cancelled_at`, `me.present` (vrai si le compte
    connecté est présent, faux une fois les présences saisies sans lui, null avant la saisie). Nombre de requêtes constant ;
  - `GET /api/events/{event}` (`GetEventAction`, `EventDetailResource`, trois rôles) : la ligne, plus `manager` (`{id,
    uuid, first_name, last_name}` ou null), `subscriptions_count`, `attendances_recorded` et `can` (`update` et `cancel` :
    droit « gérer les événements » ; `delete` : ce droit, et ni présence, ni inscription, ni paiement ;
    `record_attendances` : droit « saisir les présences », événement non annulé dont le jour est arrivé). Jamais la liste
    des inscrits ni les cotisations (KAN-119, KAN-120) ;
  - `POST /api/events` (`CreateEventRequest`, 201) et `PUT /api/events/{event}` (`UpdateEventAction`,
    `UpdateEventRequest`), droit « gérer les événements », règles communes dans `EventRequest` : `event_type_id`
    (obligatoire, un type non masqué : 422 « Ce type d'événement n'existe pas ou a été masqué. » ; à la modification, le
    type que porte l'événement reste accepté, même masqué), `name` (255), `date_start`, `date_end` (après le début),
    `place_id` (un lieu de la liste), `manager_id` (un membre de la liste de saisie des présences : 422 « Le responsable
    doit être un membre de la chorale. » ; à la modification, le responsable actuel reste accepté). À la création, sans
    `manager_id`, le responsable est le créateur s'il est membre de la chorale (jamais le compte administrateur originel) ;
    `null` : sans responsable. `GET /api/me` le dit au front par `choir_member` (`MemberRepository::isAttendee`, une
    requête : faux pour le compte administrateur originel), qui ne propose le créateur en responsable que dans ce cas
    (relecture de la PR du front). La modification est complète (un champ facultatif absent est effacé) et ne touche ni la
    saisie des présences ni l'annulation. Réponse : la fiche. `type`, `location`, `need_payment` et `payment_amount` ne
    sont plus lus. Pour choisir le responsable, la liste des membres (`GET /api/members`) s'ouvre aussi au droit « gérer
    les événements », sans les coordonnées, comme au droit « régler les messes » (`MemberProfilePolicy::viewAny`) ;
  - `PUT /api/events/{event}/cancellation` (`SetEventCancellationAction`, `CancelEventRequest`, droit « gérer les
    événements ») : `{cancelled: true|false}` (422 « Dites si l'événement est annulé ou non. »). Annulé une seconde fois,
    il garde la date de la première annulation. Un événement annulé garde ses présences, inscriptions et paiements ; sa
    liste de saisie reste lisible, mais l'enregistrement des présences répond 422 (« Cet événement est annulé : ses
    présences ne se saisissent pas. ») ; il quitte « À saisir » et « À venir » de l'écran des présences et reste dans
    « Déjà saisis ». Le pointage (`check-in`, retiré par KAN-119) ne le refuse pas. Réponse : la fiche ;
  - `DELETE /api/events/{event}` (`DeleteEventAction`, droit « gérer les événements ») : 204 ; 422 (`event`, « Cet
    événement a des présences, des inscriptions ou des paiements : annulez-le plutôt. ») sinon. Des présences saisies à
    zéro présent ne bloquent pas : seules les lignes comptent.
- **Types et lieux** (`EventTypeController`, `PlaceController`) :
  - `GET /api/event-types` (trois rôles) : dans l'ordre ; `PUT /api/event-types` (`SaveEventTypesAction`,
    `SaveEventTypesRequest`, `EventPolicy::manageSettings`, droit « gérer les événements ») : `types`, la liste complète
    dans l'ordre (1 à 50), chacun `{id?, name, color, hidden}` ; un type sans `id` est ajouté ; un type existant absent :
    422 (« Un type d'événement ne se supprime pas : masquez-le. ») ; la répétition masquée : 422 sur `types.{i}.hidden` ;
    noms distincts sans casse ni accents (« Ce nom est déjà dans la liste. »), un `id` en double refusé (« Ce type
    d'événement est en double. »). Les types sont verrouillés (`allForUpdate`) avant la lecture : deux enregistrements
    passent l'un après l'autre. Réponse : la liste. **Piège** déjà relevé par KAN-107 : `validated()` reconstruit la liste
    règle par règle (un type sans `id` arrive après les autres), `toDTOs()` trie par rang ;
  - `GET /api/places` (trois rôles) : par nom sans casse ni accents (tri en PHP), chacun avec `events_count` ;
    `POST /api/places` (201), `PUT` et `DELETE /api/places/{place}` (droit « gérer les événements » ; `{place}` limité à 18
    chiffres ; lieu inconnu : 404 avant la validation, lu par `SavePlaceRequest`) : `name` (100, unique sans casse ni
    accents : « Ce lieu existe déjà. » ; index unique en filet, course convertie en 422 par `SavePlaceAction`, seule la
    violation de l'index du nom reconnue), `address` (255), `latitude` (-90 à 90) et `longitude` (-180 à 180) ensemble
    (« Donnez la longitude avec la latitude. »), arrondies à six décimales ; modification complète. Supprimer un lieu qui
    sert, même à un événement passé ou annulé : 422 (`place`, « Ce lieu sert à des événements : il ne se supprime pas. »).
- **Adresses** : toutes les routes `/api/events/{event}` (fiche, modification, annulation, suppression, présences, pointage,
  inscription, cotisations) prennent l'UUID (`whereUuid`), traduit par `Route::bind('event')` (`AppServiceProvider`,
  `EventRepository::idForUuid`) comme pour les messes et les comptes : UUID inconnu, 0 puis 404 ; valeur qui n'est pas un
  UUID, 0 sans requête ; le numéro donne un 404. **Toute nouvelle route qui nomme `{event}` doit garder `whereUuid` et lire
  l'événement** (`EventAddressTest` les parcourt toutes, sauf les cotisations, qui ne lisent pas l'événement et seront
  remplacées par KAN-120). L'inscription par un tiers (`subscribe`, remplacée par KAN-119) lit l'événement
  (`findWithoutRelations`) : la PR avait retiré `findById`, qu'elle appelait encore, et la route répondait 500 (revue de la
  PR). Son `user_id` et celui du pointage prennent `bail` et une borne avant `exists` : sous PostgreSQL, une valeur hors de
  `bigint` finissait en 500.
- **Réponses existantes** : l'écran des présences (`attendance-overview`) donne `uuid`, `type` en objet et `place` (objet
  ou null) au lieu de `location` ; son filtre `?type=` prend l'identifiant d'un type ; la liste de saisie
  (`data.event.uuid`) et l'historique de présence (`uuid`, `type` en objet) portent l'UUID. Types et lieux des trois
  groupes de l'écran des présences sont lus en une fois (`loadTypeAndPlace`) : sept requêtes quel que soit le nombre
  d'événements.
- **Verrous** : modification, annulation, suppression, saisie des présences et pointage verrouillent l'événement
  (`findForUpdate`) ; création et modification verrouillent leur lieu en partage (`PlaceRepository::lockForEvent`,
  `FOR SHARE`) : un lieu supprimé entre la validation et l'écriture donne un 422 sur `place_id` (« Ce lieu vient d'être
  supprimé : choisissez-en un autre. ») plutôt qu'une erreur 500 sur la clé étrangère ; la suppression d'un lieu le
  verrouille (`FOR UPDATE`) avant de chercher ses événements, sa modification aussi. Le responsable n'est pas verrouillé :
  aucune route ne supprime de compte (`nullOnDelete` en filet).
- **Fin après le début** : `date_end` est comparée à `date_start` comme les deux seront enregistrées (`ChoirTime::parse`),
  et non par la règle `after` de Laravel, qui comparait deux textes : une date sans décalage mêlée à une date en UTC
  laissait passer une fin avant le début (revue de la PR ; le front envoie toujours la même forme).
- **Retour arrière de la migration** : seules les quatre valeurs de l'ancien enum `EventType` sont reprises dans `type` ;
  une Récollection ou un type ajouté redeviennent `autre` (sinon, le code d'avant finirait en 500 en lisant l'événement,
  revue de la PR).
- **Non traité, relevé par la revue** : l'unicité des noms de lieux, contrôlée en PHP, ne tient pas face à deux ajouts
  simultanés « Salle A » et « salle a » (l'index ne bloque que les noms identiques) ; pas d'index sur `events.place_id` ni
  `events.manager_id` (négligeable aux volumes actuels).
- Jeux de données : `EventReferenceSeeder` (types par leur code, lieux repris par leur nom) ; `EventFactory` (`ofType`,
  `startingAt`, `at` pour le lieu, `recorded`, `cancelled`). Le script local `peupler-base-locale.php` (hors des repos) est
  adapté.
- Requêtes Bruno `events/*` : `types` (range `eventTypes` et `rehearsalTypeId`), `places`, `places-create` (range
  `placeId`), `places-update`, `create` (range `eventUuid`), `list`, `show`, `update`, `attendance-overview`,
  `attendances-get`, `attendances-put`, `cancellation`, `types-save`, `delete`, `places-delete` ; `me/attendances` et
  `rankings/attendance` mises à jour.
- **Vérifié** (branche `feature/kan-117-kan-118-evenements`) :
  - tests : `EventListTest` (19 : deux périodes et leur ordre, fin du jour de la chorale à la seconde, événement qui finit
    maintenant, annulé dans sa période, format exact d'une ligne, `me.present`, filtre par type masqué compris, 20 par page
    et liens qui gardent les filtres, même heure, requêtes invalides, droits, requêtes constantes), `EventDetailTest`,
    `CreateEventTest`, `UpdateEventTest`, `CancelEventTest`, `DeleteEventTest`, `EventAddressTest`, `EventTypesTest` (23),
    `PlacesTest` (25), `EventReferencesMigrationTest` (4 : état d'avant, UUID, types et lieux repris avec espaces, casse,
    accents et coupure à 100 caractères, lieu déjà listé repris, retour arrière puis migration rejouée), et les tests des
    présences, de l'historique, du classement et des droits passés aux types et aux UUID ; verrous sous PostgreSQL ;
  - suite complète sous SQLite (2027 réussis, 21 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2048 réussis),
    `vendor/bin/pint --test` ;
  - base de dev : migrations jouées (52 événements repris : répétitions, messes, concerts et « Événement particulier » ;
    3 lieux tirés des lieux saisis, 2 événements sans lieu) ; appels réels par
    jetons d'essai (admin, membre ; supprimés ensuite) : types, lieux, liste « À venir » et « Passés » avec `me.present`,
    lieu ajouté (coordonnées arrondies) puis doublon sans casse refusé, événement créé (responsable : le créateur), modifié
    (responsable effacé), annulé, présences refusées avant le jour J, rétabli, lieu qui sert refusé à la suppression,
    numéro de l'événement en 404, écran des présences filtré par type, types enregistrés tels quels, événement puis lieu
    supprimés (204) ; le membre lit la liste, la fiche (`can` tout faux) et les lieux, et reçoit un 403 à la création, à la
    suppression, aux types et aux lieux.
- **Vérifié en préprod** (5 décembre 2026, après la fusion) : commit de la fusion (`fb98d93`) déployé, workflow « Deploy »
  vert ; migrations `2026_12_05_100001` à `2026_12_05_100003` jouées au démarrage à 7 h 11 UTC (journal du déploiement) ;
  à la clôture du lot, `GET /api/event-types`, `/api/places`, `/api/events` et `/api/events/{uuid}`, et
  `PUT /api/events/{uuid}/cancellation`, en 401 sans jeton (routes présentes) ; `/api/events/abc` en 404.
- **Non vérifié** : en préprod, des appels avec un compte (événements repris par la migration, types et lieux).

### Inscriptions aux événements (KAN-119, lot 8)

- Décisions du cadrage du lot 8 (5 décembre 2026) : chaque événement a une **ouverture** et une **clôture** des inscriptions ;
  la clôture vaut par défaut le début de l'événement ; une répétition n'en prend pas par défaut. Le **membre s'inscrit
  lui-même**, avec un message et un motif facultatifs (« Invitation », « Absence possible », « Autre ») ; ses **invités** sont
  choisis parmi les externes (un invité inconnu se signale dans le message, le bureau crée l'externe). « **Annuler mon
  inscription** » exige un message, prend effet tout de suite et prévient le **responsable** par courriel ; on se réinscrit
  tant que les inscriptions sont ouvertes. La liste nominative est pour le responsable et le droit « gérer les
  événements ». Les anciennes routes `subscribe` et `check-in` (un tiers inscrit ou pointe un membre) sont retirées.
- **Modèle** :
  - `events` (migration `2026_12_05_200001`) : `subscriptions_enabled` (faux par défaut), `subscriptions_open_at` (vide :
    tout de suite) et `subscriptions_close_at` (vide : au début de l'événement). Les événements existants n'en prennent pas,
    sauf ceux qui ont déjà des inscrits (ancienne route), pour que ces inscriptions restent lisibles. `Event::subscriptionsCloseAt`
    (la date fixée, jamais après le début, même si le début a été avancé depuis) et `Event::subscriptionsStatus`
    (`SubscriptionsStatus` : `none` sans inscriptions ; `closed` si l'événement est annulé ou la clôture atteinte ;
    `planned` avant l'ouverture ; `open` sinon). Une clôture tombant pile maintenant ferme ; une ouverture pile maintenant
    ouvre ;
  - `event_subscriptions` (migration `2026_12_05_200002`, une ligne par membre et par événement, index existant) : `reason`
    (`SubscriptionReason` : `invitation`, `possible_absence`, `other`), `message`, `cancelled_at`, `cancellation_message`.
    Une annulation garde la ligne (le responsable lit le message) ; une réinscription la reprend, à la date du jour, sans
    l'annulation ;
  - `event_subscription_guests` (`EventSubscriptionGuest`, `EventSubscription::guests()`) : l'inscription, l'externe et
    `event_id`, qui redit l'événement pour l'**index unique** (`event_id`, `external_id`) : un externe est invité une fois
    par événement. Clés étrangères en cascade (supprimer un externe le retire des inscriptions). Une inscription annulée
    perd ses invités : ils ne sont plus attendus, et un autre membre peut les inviter.
- **Réglage, dans « Nouvel événement » et « Modifier l'événement »** (`EventRequest`, `EventDTO::subscriptionAttributes`) :
  `subscriptions_enabled` (booléen), `subscriptions_open_at`, `subscriptions_close_at` (dates, à l'heure de la chorale sans
  décalage). Contrôles, seulement quand l'événement en prend : l'ouverture précède la clôture (« L'ouverture des
  inscriptions doit précéder leur clôture. »), ou le début sans clôture (« … précéder le début de l'événement. ») ; la
  clôture tombe au plus tard au début (« Les inscriptions doivent être closes au plus tard au début de l'événement. ») ;
  messages en français pour une date illisible et un choix qui n'est pas un booléen. Sans `subscriptions_enabled` (écran
  d'avant KAN-119), la création prend la valeur du type (non pour une répétition, oui sinon, `CreateEventAction`) et la
  modification garde le réglage ; `false` efface les dates et **garde les inscrits** (ils se relisent si on rouvre).
- **Routes** (`EventSubscriptionController`, `{event}` par UUID, `whereUuid`) :
  - `PUT /api/events/{event}/subscription` (`SaveOwnSubscriptionAction`, `SaveSubscriptionRequest`,
    `EventPolicy::subscribe` : tout membre, sur la route avec la classe) : s'inscrire, ou modifier son inscription
    (motif, message, invités remplacés ; la date d'inscription reste). Corps facultatif : `reason`, `message` (1000
    caractères), `guest_ids` (10 au plus, distincts, identifiants de 18 chiffres au plus). Inscriptions qui ne sont pas
    ouvertes : 422 sur `subscription` (« Cet événement ne prend pas d'inscriptions. », « Les inscriptions à cet événement ne
    sont pas encore ouvertes. », « … sont closes. », « Cet événement est annulé : il ne prend plus d'inscriptions. ») ;
    invité disparu : 422 sur `guest_ids` (« Un invité choisi ne fait plus partie des externes : rechargez la liste. ») ;
    invité d'un autre membre : « Hery Andria figure déjà parmi les invités d'un autre membre. ». Réponse : la fiche ;
  - `PUT /api/events/{event}/subscription/cancellation` (`CancelOwnSubscriptionAction`, `CancelSubscriptionRequest`, même
    droit) : `message` obligatoire (« Dites au responsable pourquoi vous annulez votre inscription. »), 1000 caractères.
    Possible jusqu'au **début** de l'événement, même une fois les inscriptions closes ; refus (422 sur `subscription`) sans
    inscription en cours, après le début (« L'événement a commencé : prévenez directement son responsable. ») ou pour un
    événement annulé. Réponse : la fiche ;
  - `GET /api/events/{event}/subscriptions` (`ListEventSubscriptionsAction`, `ListEventSubscriptionsRequest`) : la route
    contrôle le rôle (`viewAny`, 403 avant tout 404 pour un compte sans rôle), puis la requête lit l'événement (404) et
    appelle `EventPolicy::viewSubscriptions` avec lui : **responsable de l'événement ou droit « gérer les événements »**.
    Inscriptions en cours par nom puis prénom du membre (`MemberSortKey`), puis annulées, de la plus récente à la plus
    ancienne. Chaque ligne (`EventSubscriptionResource`) : `id`, `reason`, `message`, `guests` (`{id, last_name,
    first_name, type}`, par nom puis prénom), `subscribed_at`, `cancelled_at`, `cancellation_message`, `member` (`{id,
    uuid, last_name, first_name, nick_name, voice_group, voice}`, sans coordonnées). `meta` : `subscriptions_count`,
    `guests_count` (inscriptions en cours), `cancelled_count`. Nombre de requêtes constant.
- **Courriel au responsable** (`SubscriptionCancelledMail`, Markdown `mail.subscription-cancelled`, mis en file) : objet
  « Annulation d'une inscription : {événement} », « {Prénom Nom} a annulé son inscription à « {événement} », le samedi 12
  décembre 2026 à 17 h. Son message : … », bouton « Voir l'événement » vers `{KANTICA_FRONT_URL}/events/{uuid}`, pied
  « Vous recevez ce message parce que vous êtes responsable de cet événement. ». Date à l'heure de la chorale
  (`SubscriptionCancelledMail::formatDate` : « à 17 h », « à 17 h 30 »). Envoyé après la transaction ; aucun sans
  responsable, ni quand le responsable annule sa propre inscription. Tant qu'aucun SMTP n'est configuré, il part dans les
  journaux.
- **Fiche et liste** : chaque ligne de la liste (`EventResource`) porte `subscriptions_status` et `me.subscribed`
  (inscription en cours ; `subscribed_me`, calculée en SQL comme `present_me`). La fiche (`EventDetailResource`) ajoute
  `subscriptions_enabled`, `subscriptions_open_at` et `subscriptions_close_at` (telles que saisies, pour le formulaire ; le
  front affiche la clôture ou, sans elle, le début), `subscriptions_count` (inscriptions **en cours** désormais),
  `guests_count`, `me.subscription` (`OwnSubscriptionResource` : l'inscription du compte connecté, même annulée, avec ses
  invités, ou null ; posée par `GetEventAction`), et dans `can` : `subscribe` (droit, inscriptions ouvertes),
  `cancel_subscription` (inscription en cours, événement à venir), `view_subscriptions`. Jamais l'inscription d'un autre.
  `can.delete` tient compte des inscriptions annulées (elles bloquent la suppression, comme dans `DeleteEventAction`).
- **Externes** (KAN-115) : `GET /api/externals` s'ouvre à **tout membre** (`ExternalPolicy::viewAny`), qui y cherche ses
  invités ; `phone` et `member` n'y figurent que pour qui gère les membres (`ExternalPolicy::viewDetails`, clés absentes
  sinon). Ajout, modification et suppression restent à « gérer les membres ».
- **Retiré** : `POST /api/events/{event}/subscribe` et `POST /api/events/{event}/check-in` (404), avec
  `SubscribeToEventAction`, `CheckInMemberAction`, leurs requêtes et DTO, `RegisterMemberRequest`,
  `EventRegistrationResource` (sans route), `EventRepository::findSubscription` et `EventPolicy::manageRegistrations`. Les
  présences se saisissent par la liste (KAN-12, KAN-121). Les sections plus anciennes qui citent l'inscription par un tiers
  ou le pointage décrivent l'état d'avant.
- **Verrous** : inscription et annulation verrouillent l'événement (`findForUpdate`) puis l'inscription du membre : deux
  écritures sur un même événement (deux inscriptions qui invitent le même externe, une inscription et la fermeture des
  inscriptions) passent l'une après l'autre ; les invités sont verrouillés en partage (`ExternalRepository::lockExistingForShare`,
  `FOR SHARE`) : un externe supprimé entre la validation et l'écriture donne le 422 plutôt qu'une erreur 500. L'index unique
  reste le filet.
- Jeux de données : `EventFactory::withSubscriptions($openAt, $closeAt)` ; le script local `peupler-base-locale.php` ouvre
  les inscriptions des événements qu'il crée, sauf les répétitions (comme l'application).
- Requêtes Bruno `events/subscription-save`, `subscriptions`, `subscription-cancel` (après `update`, qui ouvre les
  inscriptions) ; `create`, `update` et `show` documentent le réglage et les nouveaux champs.
- **Vérifié** (branche `feature/kan-119-inscriptions`) :
  - tests : `EventSubscriptionsTest` (39 : inscription complète et vide, modification, neuf fenêtres d'inscription dont les
    bornes à la seconde et un début avancé, invité unique par événement et libéré par une annulation, invité inconnu, dix
    corps invalides, annulation avec message et courriel au responsable, gabarit du courriel, pas de courriel sans
    responsable ni à soi-même, annulation possible jusqu'au début, refus sans inscription, après le début et pour un
    événement annulé, réinscription, droits des rôles, compte sans rôle, en attente et invité, événement inconnu, liste du
    responsable (ordre, format, `meta`, sans coordonnées), liste réservée au responsable et au droit, requêtes constantes,
    fiche sans l'inscription des autres, état des inscriptions dans la liste, verrous sous PostgreSQL),
    `EventSubscriptionWindowTest` (14 : valeur par type, dates à l'heure de la chorale, dates ignorées sans inscriptions,
    huit réglages invalides, clôture au début, modification qui garde, remplace ou ferme en gardant les inscrits, migration
    qui garde les inscrits existants), `EventDetailTest`, `EventListTest`, `EventAddressTest` (anciennes routes en 404),
    `ExternalsTest` (liste ouverte aux membres sans téléphone ni rattachement), `UserRightsTest` ;
  - suite complète sous SQLite (2116 réussis, 23 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2139 réussis)
    après la remise sur `develop`, `vendor/bin/pint --test` ;
  - base de dev : migrations jouées ; appels réels par jetons d'essai (admin, membre) : un concert créé sans réglage prend
    les inscriptions, une répétition non ; le membre lit les externes sans téléphone ni rattachement, s'inscrit avec un
    invité (`me.subscription`, comptes, `can`), reçoit un 403 sur la liste ; l'admin se voit refuser le même invité (422),
    lit la liste ; ancienne route `subscribe` en 404 ; annulation sans message refusée, puis annulée (invités libérés,
    `can.cancel_subscription` faux), seconde annulation refusée ; courriel lu dans `storage/logs/laravel.log` (destinataire
    le responsable, « dimanche 27 décembre 2026 à 16 h », lien vers le front) ; l'admin reprend l'invité libéré ; liste avec
    l'annulation et son message.
- **Vérifié en préprod** (5 décembre 2026, après la fusion) : commit de la fusion (`8d5678f`) déployé, workflow « Deploy »
  vert ; migrations `2026_12_05_200001` et `2026_12_05_200002` jouées au démarrage à 7 h 45 UTC (journal du
  déploiement) ; à la clôture du lot, `PUT /api/events/{uuid}/subscription`, `PUT …/subscription/cancellation` et
  `GET …/subscriptions` en 401 sans jeton (routes présentes).
- **Non vérifié** : en préprod, des appels avec un compte ; un envoi réel du courriel (aucun SMTP).

### Saisie des présences sur le tableau des inscrits (KAN-121, lot 8)

- Décisions du cadrage du lot 8 (5 décembre 2026) : pour un événement qui prend des inscriptions, la saisie part du
  **tableau des inscrits**, avec une recherche parmi les membres et les externes pour ajouter quelqu'un ; la vue par pupitre
  (toute la chorale) reste en option, et le choix est **mémorisé par personne** ; sans inscriptions, la vue par pupitre est
  la vue par défaut. Les **présences des externes** sont enregistrées, mais **jamais dans les classements**. L'en-tête
  rappelle le type, la date et le lieu ; le surnom s'affiche.
- **Modèle** : `event_external_checks` (migration `2026_12_05_300001`, `EventExternalCheck`, `Event::externalChecks()`,
  `External::eventChecks()`) : événement et externe, index unique (`event_id`, `external_id`), clés étrangères en cascade
  (supprimer l'externe ou l'événement retire ses présences). Table **à part** de `event_checks` : les classements (Top 7,
  Top 3), l'historique de présence, `present_count` et les comptes de la liste « À saisir » ne lisent que `event_checks`,
  et ne comptent donc jamais un externe.
- **Lecture** (`GET /api/events/{event}/attendances`, `ListEventAttendancesAction`, `EventAttendanceResource`) :
  - `event` : en plus de `id`, `uuid`, `name`, `date_start` : `date_end`, `type` (format de `EventTypeResource`), `place`
    (`{id, name}` ou null) et `subscriptions_enabled` (`EventRepository::findForAttendances`) ;
  - chaque membre : `nick_name` et `subscribed` (inscription en cours, `EventSubscriptionRepository::activeUserIds`) ;
  - `externals` : les externes **invités** par une inscription en cours (`guest_of` : identifiant du membre qui invite,
    `EventSubscriptionRepository::guestHosts`) ou **déjà présents** (`guest_of` null sans invitation), par nom puis prénom
    (`ExternalRepository::findMany`) : `id`, `last_name`, `first_name`, `type`, `guest_of`, `present` ; ni téléphone ni
    rattachement. Les autres externes se cherchent par `GET /api/externals` (ouvert à tout membre depuis KAN-119) ;
  - `present_count` et `total_count` restent ceux des membres.
- **Enregistrement** (`PUT`, `RecordAttendancesRequest`, `RecordAttendancesAction`) : `present_external_ids`, facultatif, est
  la liste complète des externes présents (1000 au plus, distincts, identifiants de 18 chiffres au plus), synchronisée dans
  la même transaction que les membres (ajouts en `insertOrIgnore`, retraits) ; **sans la clé, leurs présences ne changent
  pas** (écran d'avant KAN-121). Les externes sont verrouillés en partage (`ExternalRepository::lockExistingForShare`) : un
  externe supprimé entre-temps donne un 422 sur `present_external_ids` (« Un externe coché ne fait plus partie des
  externes : rechargez la liste. ») et rien n'est enregistré. Droit inchangé : « saisir les présences ».
- **Suppression d'un événement** : une présence d'externe la bloque aussi (`EventRepository::hasRecords`, `has_external_checks`
  de la fiche pour `can.delete`).
- **Préférence** `attendance_view` (`UserPreferences`, `UpdatePreferencesRequest` : `subscribers`, `choir` ou null ; 422
  « La vue de la saisie des présences doit être « Inscrits » ou « Toute la chorale ». » sinon) : la vue choisie par la
  personne pour les événements qui prennent des inscriptions.
- Requêtes Bruno `events/attendances-get` et `attendances-put` documentées (`present_external_ids`).
- **Retours de la revue** : un message par règle pour les identifiants d'externes (`integer`, `min`, `max`, `distinct`),
  au lieu d'un repli « Cet externe n'existe pas » pour toutes ; la liste de saisie ne donne volontairement que les
  externes attendus et présents, les autres se cherchent par `GET /api/externals` (commentaire de
  `ListEventAttendancesAction`) ; le test de la suppression bloquée vérifie aussi que la présence de l'externe reste.
- **Hors ticket** : `CreateEventTest` ne figeait pas l'horloge et créait un événement le 5 décembre 2026 à 17 h (heure de
  la chorale) en attendant le statut `upcoming` : il échouait depuis ce jour-là à 14 h UTC, sur `develop` comme sur toute
  PR. Horloge figée au 5 décembre 2026 à 11 h UTC, comme dans les autres tests des événements. Contrôle des autres dates
  écrites en dur : suite complète sous SQLite avec l'horloge avancée au 1er mars 2027 puis au 15 janvier 2028
  (`travelTo` ajouté le temps du contrôle à `tests/TestCase.php`, non commité) : 2183 réussis, 24 ignorés, les deux fois.
- **Vérifié** (branche `feature/kan-121-presences-inscrits`) :
  - tests : `EventAttendancesSubscribersTest` (en-tête complet et sans lieu ni inscriptions, surnom et inscription de chaque
    membre, inscription annulée, externes invités et présents sans les autres, enregistrement, correction, clé absente,
    autre événement intact, externe inconnu, six listes invalides, membre refusé, hors classements et historique,
    suppression bloquée, externe supprimé, doublon refusé par la base), `PreferencesTest` (vue enregistrée, remise à null,
    valeur inconnue refusée, valeur rangée invalide ignorée), et les tests existants des présences, de la fiche, de la
    suppression, des classements et de l'historique ;
  - suite complète sous SQLite (2183 réussis, 24 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2207 réussis),
    `vendor/bin/pint --test` ;
  - base de dev : migration jouée ; appels réels (jetons d'essai admin et membre) sur un concert d'essai du jour : le membre
    s'inscrit avec un invité, la lecture donne l'en-tête complet, l'inscrit (`subscribed`) et l'invité (`guest_of`) ;
    enregistrement d'un membre et de deux externes (l'invité et un externe sans invitation), externe inconnu refusé (422,
    rien d'écrit), clé absente (externes gardés), membre sans le droit refusé (403), `can.delete` faux ; préférence
    enregistrée puis remise à null ;
  - écran de saisie du front contre ce back (voir la section KAN-121 de `kantica-front/CLAUDE.md`).
- **Vérifié en préprod** (5 décembre 2026, après la fusion) : commit de la fusion en ligne (`/version.txt`), migration
  `2026_12_05_300001` jouée au démarrage (journal du déploiement).

### Cotisations des événements (KAN-120, lot 8)

- Décisions du cadrage du lot 8 (5 décembre 2026) : une cotisation est un **montant par personne**, seulement sur un
  événement qui prend des inscriptions ; les **invités paient aussi**, à la charge du membre qui les invite ; un inscrit
  fait **plusieurs paiements** (montant, date, commentaire) ; un paiement erroné est **annulé, jamais effacé** ; on ne paie
  **jamais plus que dû** ; le tableau dit dû, payé et reste ; la saisie revient au droit « suivre les cotisations »
  (KAN-114) ; le membre voit sa situation sur la fiche et dans « Mes cotisations » du Profil ; un inscrit qui annule ne doit
  plus rien. L'ancien modèle des paiements, jamais branché sur un écran, est remplacé.
- **Modèle** (migration `2026_12_05_950001`) :
  - `events.dues_amount` (entier positif, en ariary ; null : pas de cotisation) ;
  - `event_dues_payments` (`EventDuesPayment`, `Event::duesPayments()`, `User::duesPayments()`) : événement et membre (clés
    en cascade), `amount`, `paid_on` (date), `comment` (500 caractères), `recorded_by`, `cancelled_at` et `cancelled_by`
    (comptes en `nullOnDelete` : le paiement reste si le compte disparaît) ; index (`event_id`, `user_id`) et `user_id` ;
  - retirés : `events.need_payment` et `payment_amount`, `event_subscriptions.has_paid` et `paid_at`, tables
    `event_payments` et `user_payments`, avec `EventPayment`, `UserPayment`, `PaymentController`, `PaymentRepository`,
    `RecordUserPaymentAction`, leurs requêtes, DTO et Resources, et les routes `/api/events/{event}/payments`,
    `/payments/users` et `/payments/record` (404) ;
  - si l'ancien modèle porte des données, la migration **s'arrête** sans rien changer et les compte : les reprendre est une
    décision métier. Son `down()` rend l'ancien modèle, la cotisation devenant `need_payment` et `payment_amount`.
- **Situation d'une personne** (`App\Support\DuesSituation`) :
  - dû : montant × (1 + invités de l'inscription en cours) ; rien sans cotisation, pour une inscription annulée ou un
    événement annulé ;
  - payé : somme des paiements non annulés ;
  - reste : dû moins payé (0 au moins) ; trop-perçu : payé moins dû (à rendre), dès qu'une annulation ou des invités retirés
    font baisser le dû ;
  - montants en ariary, entiers ; dans les messages, `App\Support\Ariary::format` (« 12 500 Ar » : espace fine insécable
    entre les milliers et espace insécable avant l'unité, comme `formatAriary` du front, `src/lib/ariary.ts`).
- **Formulaire de l'événement** (`EventRequest`, `EventDTO::subscriptionAttributes`) :
  - `dues_amount` : entier de 1 à 10 000 000, ou null ;
  - il demande `subscriptions_enabled: true` dans la même requête (422 « Une cotisation demande des inscriptions : activez
    les inscriptions ou retirez la cotisation. ») ; sans la clé, la cotisation ne change pas (écran d'avant KAN-120) ;
    fermer les inscriptions la retire ;
  - le montant se modifie même après des paiements (le reste suit) ; la retirer, ou fermer les inscriptions, est refusé tant
    qu'il reste des paiements non annulés (`UpdateEventAction`, événement verrouillé) : 422 sur `dues_amount`, « Des
    paiements sont enregistrés pour cette cotisation : annulez-les avant de retirer la cotisation ou les inscriptions. ».
- **Routes** (`EventDuesController`, droit « suivre les cotisations » sur la route, avec la classe : 403 avant tout 404 ;
  `{event}` par UUID ; chaque réponse est le tableau à jour) :
  - `GET /api/events/{event}/dues` (`ListEventDuesAction`, `EventDuesRowResource`) : inscriptions en cours par nom puis
    prénom du membre, puis inscriptions annulées qui ont des paiements, de la plus récente à la plus ancienne. Chaque ligne :
    `member` (`{id, uuid, first_name, last_name, nick_name, voice_group, voice}`), `subscription` (`guests_count`,
    `cancelled_at`), `due`, `paid`, `remaining`, `overpaid`, et `payments`, annulés compris, du plus ancien au plus récent
    (`DuesPaymentResource` : `id`, `amount`, `paid_on`, `comment`, `recorded_by`, `recorded_at`, `cancelled_at`,
    `cancelled_by` ; les comptes en `{id, uuid, first_name, last_name}`, null si le compte a disparu). `meta` : `dues_amount`
    et `totals` (`due`, `paid`, `remaining`, `overpaid`, `owing_count` : personnes qui doivent encore, `settled_count` :
    personnes à jour). Nombre de requêtes constant ;
  - `POST /api/events/{event}/dues/payments` (`RecordDuesPaymentAction`, `RecordDuesPaymentRequest`) : `member_id`
    (identifiant du compte), `amount` (1 à 10 000 000), `paid_on` (`AAAA-MM-JJ`, jamais après le jour de la chorale,
    `ChoirTime::today()`), `comment` (facultatif, 500 caractères), messages en français. Dans une transaction, l'événement
    puis l'inscription sont verrouillés (`findForUpdate`), puis le reste est relu : 422 sur `member_id` sans inscription en
    cours (« Cette personne n'est pas inscrite à l'événement. »), sur `amount` au-delà du reste (« Le paiement dépasse le
    reste à payer (5 000 Ar). », « Cette personne a déjà tout payé. »), sur `dues` pour un événement sans cotisation ou
    annulé. 201 ;
  - `PUT /api/events/{event}/dues/payments/{payment}/cancellation` (`CancelDuesPaymentAction`) : le paiement reste, avec la
    date et l'auteur de l'annulation, et ne compte plus ; une seconde annulation ne change rien. Permise même sur un
    événement annulé ou sans cotisation (corriger une erreur reste possible). `{payment}` limité à 18 chiffres ; un paiement
    d'un autre événement donne un 404.
- **Fiche d'un événement** (`EventDetailResource`) : `dues_amount` ; `me.dues` (`due`, `paid`, `remaining`, `overpaid` du
  compte connecté, `paid_me` calculé en SQL par `EventRepository` ; null s'il ne doit rien et n'a rien payé) ;
  `can.track_dues` (le droit, et une cotisation sur l'événement). Jamais la situation des autres. Un paiement, même annulé,
  bloque la suppression de l'événement (`EventRepository::hasRecords`, `has_payments`).
- **« Mes cotisations »** (`GET /api/me/dues`, `MyDuesController`, `ListMyDuesAction`, `MyDuesResource` ; tout compte qui
  lit les événements, compte en attente refusé) : le compte connecté seulement. Chaque événement non annulé où il doit une
  cotisation (inscription en cours), et chaque événement où il a un paiement non annulé (inscription ou événement annulés
  depuis : trop-perçu), du plus récent au plus ancien : `event` (format d'une ligne de la liste, sans `me`), `dues_amount`,
  `due`, `paid`, `remaining`, `overpaid`, et `payments` non annulés (`id`, `amount`, `paid_on`, sans le commentaire).
  `meta` : `remaining` et `overpaid`, tous événements confondus. Nombre de requêtes constant.
- **Verrous** : enregistrer un paiement, modifier l'événement, s'inscrire (KAN-119) et annuler un paiement verrouillent
  l'événement : un paiement et une inscription modifiée (invités ajoutés ou retirés), deux paiements, ou un paiement et le
  retrait de la cotisation passent l'un après l'autre, et le reste est toujours lu à jour.
- Requêtes Bruno `events/dues` (range `duesMemberId`), `dues-record` (range `duesPaymentId`), `dues-cancel` et `me/dues` ;
  `events/update` envoie et documente `dues_amount`.
- **Vérifié** (branche `feature/kan-120-cotisations`) :
  - tests : `EventDuesTest` (47 : ligne au format exact et totaux, tableau vide, auteur supprimé, requêtes constantes ;
    paiement enregistré, plafond du reste avec le montant dans le message, paiement annulé qui ne compte plus, invités retirés
    puis trop-perçu, seule une inscription en cours paie, événement sans cotisation ou annulé, seize corps invalides, date du
    jour de la chorale ; annulation gardée, idempotente, possible sur un événement annulé, quatre 404 ; droits avec 403 avant
    le 404, commission et admin, invité et compte en attente ; `me.dues` et `can.track_dues` de la fiche ; cotisation à la
    création, qui demande les inscriptions, montants invalides, montant modifié après des paiements, retrait refusé avec des
    paiements, inscriptions fermées qui retirent la cotisation ; verrou sous PostgreSQL), `MyDuesTest` (5 : liste complète et
    son ordre, événement annulé sans paiement absent, inscription annulée avec un paiement, liste vide, requêtes constantes,
    invité et compte en attente),
    `DuesMigrationTest` (3 : nouveau modèle, retour arrière puis migration rejouée, arrêt sur chaque sorte de donnée de
    l'ancien modèle), et `EventDetailTest`, `DeleteEventTest`, `EventAddressTest`, `UserRightsTest` mis à jour ;
  - suite complète sous SQLite (2237 réussis, 25 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2262 réussis),
    `vendor/bin/pint --test` ;
  - base de dev : migration jouée ; appels réels par jetons d'essai (admin, membre) sur un concert d'essai du jour, avec un
    inscrit et son invité :
    - cotisation refusée sans inscriptions et à 0 (422), puis posée à 10 000 (`can.track_dues`) ;
    - tableau : dû de 20 000 (l'inscrit et son invité) ;
    - paiement de 25 000 refusé (« Le paiement dépasse le reste à payer (20 000 Ar). »), date du lendemain refusée,
      personne non inscrite refusée ; paiement de 15 000 enregistré (201, avec son auteur) ;
    - le membre lit `me.dues` (reste 5 000) et « Mes cotisations », et reçoit un 403 sur le tableau et sur l'enregistrement ;
    - ancienne route `/payments` en 404 ;
    - avec le paiement, retrait de la cotisation et fermeture des inscriptions refusés (422) ; montant passé à 12 000 ;
    - annulation (date et auteur, payé à 0), seconde annulation sans effet, paiement inconnu en 404 ;
    - cotisation retirée une fois le paiement annulé ; `can.delete` reste faux (le paiement annulé reste).
- **Vérifié en préprod** (5 décembre 2026, après la fusion) : `/version.txt` = `3cd9f95`, CI et déploiement verts ; migration
  `2026_12_05_950001_replace_event_payments_with_dues` jouée au démarrage à 16 h 21 UTC (journal du déploiement) ;
  `GET /api/me/dues` et `GET /api/events/{uuid}/dues` en 401 sans jeton (routes présentes), une route inconnue en 404.
- **Non vérifié** : en préprod, des appels avec un compte (aucune cotisation ni aucun paiement saisis).

### Historique des modifications d'un événement (KAN-123, lot 8)

- Décision du cadrage du lot 8 (Q28, 5 décembre 2026) : un **journal** des inscriptions, des paiements de cotisation et des
  présences de l'événement : **qui, quand, quoi**, avec l'ancienne et la nouvelle valeur. Lecteurs : le responsable de
  l'événement et le droit « gérer les événements » ; les lignes des paiements demandent en plus « suivre les cotisations ».
  Affiché replié en bas de la fiche (« Historique des modifications »), du plus récent au plus ancien. **Personne ne peut le
  modifier** ; une inscription annulée y reste visible.
- **Modèle** (migration `2026_12_05_970001`) : `event_history_entries` (`EventHistoryEntry`, sans `updated_at`) : `event_id`
  (cascade : l'historique part avec l'événement), `type` (`App\Enums\EventHistoryType`), `author_id` (`nullOnDelete`) et
  `author_name`, `subject_name` (la personne concernée ; null pour les présences), `lines` (JSON, liste de `{label, old, new}` :
  `old` à null pour une valeur qui n'existait pas avant), `created_at` ; index (`event_id`, `created_at`, `id`) et
  `author_id`. **Textes figés à l'écriture** : noms (« Prénoms Nom » ; « Nom non renseigné », « Compte inconnu »), montants
  (`Ariary::format`), jours (« 1er décembre 2026 ») : un compte renommé ou supprimé, un externe supprimé, ne changent rien à
  ce qui est écrit.
- **Types** : `subscription_created`, `subscription_updated`, `subscription_cancelled`, `subscription_resumed` (inscription
  reprise après une annulation), `payment_recorded`, `payment_cancelled`, `attendances_recorded` (première saisie),
  `attendances_corrected`, `external_deleted` (un externe supprimé quitte les invités et les présents de l'événement).
- **Écriture** (`App\Services\EventHistoryService`) : par les actions qui changent, dans leur transaction, après le
  changement ; aucune route n'écrit dans l'historique.
  - Inscription (`SaveOwnSubscriptionAction`, `CancelOwnSubscriptionAction`, KAN-119) : l'inscription est relue avant le
    changement (`subscriptionState`, `SubscriptionStateDTO`). Création ou reprise : « Motif », « Message », « Invités », ceux
    qui sont remplis. Modification : seulement ce qui change, « Sans motif », « Sans message » ou « Aucun invité » pour une
    valeur absente ; une modification qui ne change rien n'écrit rien (invités comparés par identifiants, dans n'importe quel
    ordre). Annulation : « Message d'annulation », et les invités libérés (« Invités : Aina Andry → Aucun invité »).
  - Paiement (`RecordDuesPaymentAction`, `CancelDuesPaymentAction`, KAN-120) : « Montant », « Date du paiement »,
    « Commentaire » s'il y en a un. Annulation : « Paiement de 5 000 Ar du 1er décembre 2026 : Enregistré → Annulé », une
    fois (la seconde annulation, sans effet, n'écrit rien). Personne concernée : l'inscrit ; auteur : qui saisit.
  - Présences (`RecordAttendancesAction`, KAN-12 et KAN-121, qui reçoit l'auteur par `RecordAttendancesDTO::recordedBy`) : une
    ligne par personne qui change, membres par nom puis prénom, puis externes (« Feno Rabe (externe) »). Première saisie :
    « Présent » pour chaque présent, écrite même à 0 présent (elle fait passer l'événement en « Déjà saisis ») ; correction :
    « Absent → Présent » ou « Présent → Absent », écrite seulement si quelqu'un change.
  - Suppression d'un externe (`DeleteExternalAction`, KAN-115, qui reçoit l'auteur) : avant la suppression, une ligne par
    événement où il figurait, à son nom : « Invités de Malala Nirina : Aina Andry, Feno Rabe → Aina Andry », « Présence :
    Enregistrée → Retirée » (`EventSubscriptionRepository::hostingExternal`, `EventRepository::eventIdsWithExternalPresent`).
    **Ordre des verrous** : ces événements sont verrouillés d'abord (`EventHistoryService::lockEventsOfExternal`,
    `EventRepository::lockManyForUpdate`, par identifiant croissant), puis l'externe. Une inscription et une saisie des
    présences verrouillent l'événement puis les externes qu'elles citent ; écrire dans l'historique d'un événement (clé
    étrangère, `FOR KEY SHARE` sous PostgreSQL) en tenant déjà l'externe mettrait les deux en impasse. Les événements sont
    **relus une fois l'externe verrouillé**, et c'est cette lecture qui fait foi (`recordExternalDeleted`) : plus aucune
    inscription ni saisie des présences ne peut alors le citer. La première lecture ne sert qu'à prendre les verrous dans le
    bon ordre (revue de la PR). Reste possible : un événement où l'externe arrive entre ces deux lectures reçoit sa ligne
    (testé) sans avoir été verrouillé d'abord ; une impasse n'y survient que si une autre écriture tient cet événement en
    attendant l'externe au même instant (PostgreSQL annule alors l'une des deux, sans rien écrire). Les invités de toutes
    les inscriptions concernées sont lus en une requête, et l'auteur une fois : le nombre de requêtes ne dépend pas du
    nombre d'événements de l'externe (revue de la PR).
  - Hors historique : les changements de l'événement lui-même (titre, dates, cotisation, annulation : KAN-117), que la
    décision Q28 ne couvre pas.
- **Lecture** : `GET /api/events/{event}/history?page=` (`EventHistoryController`, `ListEventHistoryAction`,
  `ListEventHistoryRequest`, `EventHistoryEntryResource`) : 20 lignes par page, de la plus récente à la plus ancienne (dans
  une même seconde, la dernière écrite d'abord) ; `page` bornée par `ValidatesPage` (`ListPageTest` : dix routes). Ligne :
  `id`, `type`, `created_at`, `author`, `subject`, `lines`. La route contrôle la lecture des événements avec la classe (403
  avant tout 404) ; la requête lit l'événement (404) et appelle `EventPolicy::viewHistory` avec lui (responsable ou droit
  « gérer les événements », comme la liste des inscrits). Sans le droit « suivre les cotisations » (`trackDues`), les lignes
  des paiements sont écartées en SQL, pagination et total compris. Aucune autre méthode (405).
- **Fiche d'un événement** (`EventDetailResource`) : `can.view_history`.
- Requête Bruno `events/history` (seq 18 ; `cancellation`, `types-save`, `delete` et `places-delete` passent en 19 à 22).
- **Vérifié** (branche `feature/kan-123-historique`) :
  - tests : `EventHistoryTest` (34 : inscription créée avec motif, message et invités, inscription nue, modification réduite
    à ce qui change, motif et message retirés, modification sans changement (invités dans un autre ordre compris),
    inscription annulée restée visible, reprise après une annulation ; paiement avec montant, jour et commentaire,
    annulation écrite une fois ; première saisie des présences (membres et externe), première saisie à 0 présent,
    correction, correction sans changement ; suppression d'un externe dans chaque événement, seul invité retiré, externe
    présent nulle part, ses événements verrouillés avant lui (sous PostgreSQL), événement rejoint entre les verrous et
    l'écriture qui reçoit quand même sa ligne, même nombre de requêtes pour un ou trois événements ; ordre et format exact
    d'une ligne, 20 par page, seul l'événement demandé ; six lecteurs (bureau,
    admin, responsable, commission « gérer les événements », membre et compte sans rôle refusés), invité et compte en
    attente, lignes des paiements selon « suivre les cotisations », 404, 405 pour les quatre méthodes d'écriture, noms figés
    (membre renommé, auteur supprimé), `can.view_history`), `EventDetailTest`, `ListPageTest` ;
  - suite complète sous SQLite (2271 réussis après la revue, 26 ignorés : verrous de PostgreSQL) et sous PostgreSQL (2297
    réussis), `vendor/bin/pint --test` ;
  - base de dev : migration jouée ; appels réels par jetons d'essai (admin, membre) sur un concert d'essai : paiement
    enregistré puis annulé depuis l'écran (deux lignes, montant et jour), message de l'inscription modifié par le membre (une
    ligne « Message : Sans message → … »), même inscription renvoyée (rien d'écrit) ; historique 200 pour l'admin, 403 pour
    le membre ; `can.view_history` vrai pour l'admin, faux pour le membre.
- **Vérifié en préprod** (5 décembre 2026, après la fusion) : `/version.txt` = `bd685fd`, CI et déploiement verts ; migration
  `2026_12_05_970001_create_event_history_entries_table` jouée au démarrage à 18 h 31 UTC (journal du déploiement), sans
  donnée de référence recréée ; `GET /api/events/{uuid}/history` en 401 sans jeton (route présente), un `POST` à la même
  adresse en 405, une route inconnue en 404.
- **Non vérifié** : en préprod, un historique lu avec un compte (la table part vide : rien n'est repris d'avant le
  déploiement).

### Documentation

- **Besoin** (validé le 28 décembre 2026) : les documents que tous les membres doivent connaître (statuts, règlement, codes de
  conduite) et les informations pratiques des événements. Tous les rôles lisent ; une commission rédige, importe, classe et
  publie, avec le droit **`manage_documents`** (« gérer la documentation »). Il n'est donné à **aucun rôle au départ** :
  `app:deploy` le crée, l'admin l'a toujours et le donne à la commission dans « Commissions et droits ».
- **Tables** : `document_categories` (`name`, `code` ; « Vie courante » et « Événementiel », insérées par la migration ;
  `code` = `event` pour la seconde, clé stable) et `documents` (`uuid`, titre, description, `kind` `written` ou `imported`,
  `content` JSON, fichier, catégorie, événement facultatif, `version`, `published_at`).
- **Droits** (`DocumentPolicy`) : `viewAny` pour les trois rôles, `manage` avec le droit. Sans le droit : 403 avant tout 404 ;
  un brouillon répond 404 et n'est pas dans la liste. `Route::bind('document')` cherche par UUID.
- **Routes** : `GET /api/documents` (`?event={uuid}`), `GET /{uuid}`, `POST` (JSON, ou multipart avec `file`), `PUT /{uuid}`
  (informations), `PUT …/content`, `PUT …/publication`, `POST …/file`, `DELETE`, `GET …/pdf`, `GET …/file` (adresse signée,
  sans jeton) ; `/api/document-categories`. La liste est **complète**, sans pagination ni filtre de catégorie : quelques dizaines
  de documents, que le front filtre à la frappe.
- **Contenu** (`App\Support\DocumentContent`) : le JSON de l'éditeur du front (TipTap), 1 Mo au plus. Seuls les éléments et les
  styles connus passent : un élément inconnu ou mal placé est refusé (422), un style ou un attribut inconnu est retiré
  (collages de Word). Liens `http(s)`, `mailto:` et `tel:` seulement. **Ajouter un élément à l'éditeur** : l'ajouter aussi ici, dans
  `DocumentHtml` (export) et, côté front, dans `DocumentContentView`.
- **Deux personnes à la fois** : `version` part avec chaque modification (texte, informations, publication, remplacement du
  PDF) ; dépassée, **409** et rien n'est enregistré. Publier la fait avancer : un texte ouvert en brouillon ne s'enregistre pas
  sans savoir que les membres le lisent.
- **Publication** : un document naît en brouillon ; un document vide ne se publie pas, et un document publié ne se vide pas (422).
- **Export** (`ExportDocumentPdfAction`, dompdf, vue `exports/document`) : HTML construit et échappé par `DocumentHtml`, jamais
  celui du navigateur. `isFontSubsettingEnabled` : sans lui, les polices entières font passer un document de 67 Ko à 1,3 Mo.
- **PDF importé** : 10 Mo au plus, type lu dans le contenu, disque `config('kantica.documents.disk')` ; ouvert par une adresse
  signée, relative, de 120 minutes (10 pour un brouillon), sur le modèle des partitions (KAN-100). La version modifiable d'un
  PDF est faite par le front, qui en lit le texte et crée un nouveau document : le back n'a rien de particulier.
- **Catégories** : nom unique sans casse ni accents ; suppression refusée (422 `category`) si elle a des documents, ou pour
  « Événementiel ». `event_uuid` n'est accepté qu'avec cette catégorie.
- `bootstrap/app.php` : `content.*` échappe à `TrimStrings`, qui collerait les mots de part et d'autre d'un style.
- Requêtes Bruno `documents/*` (lancer `categories` d'abord ; `import` envoie `documents/document.pdf`).
- **Vérifié** : `DocumentsTest`, `DocumentCategoriesTest`, `DocumentFilesTest`, `DocumentContentTest`, `UserRightsTest` ; suite
  complète sous SQLite ; `pint --test` ; à l'écran, avec le vrai back local (voir le `CLAUDE.md` du front).
  Sous Windows, `SlideDeckZipAdapterTest::test_the_temporary_file_of_an_image_is_removed_once_the_archive_is_closed` échoue
  sans rapport : `tempnam` n'y garde que trois lettres du préfixe cherché.
- **Non vérifié** : PostgreSQL (Docker arrêté), les requêtes Bruno, la préprod.

### Animateurs d'une messe et Top 3 de l'animation (KAN-26)

- **Modèle** (décision du cadrage, 1er décembre 2026) : une animation est une affectation du **rôle de messe
  « Animation »** du MCD (`mass_roles`, « Animation, 1ère lecture, etc. ») à un membre pour une messe
  (`mass_role_assignments` : membre, messe, rôle). Aucune nouvelle table. La migration `2026_12_01_000000` pose un **nom
  de rôle unique** (`mass_roles.name` ; elle s'arrête et liste les noms en double s'il en existe, comme pour les types de
  partie et les thèmes), crée le rôle « Animation » s'il n'existe pas (`MassRoleName::Animation`) et pose l'index unique
  (`mass_id`, `mass_role_id`, `user_id`) ; des affectations en double ne sont pas fusionnées (chacune peut porter une
  note) : la migration s'arrête et les liste (revue de la PR). Son `down()` garde le rôle (le supprimer emporterait les
  affectations). Si la ligne disparaît, `MassRepository::animationRole()` la recrée à la saisie
  (`firstOrCreate`, qui relit la ligne si deux saisies simultanées la recréent : le nom unique n'en laisse passer qu'une,
  revue de la PR). Un test qui crée le rôle « Animation » doit le relire (`firstOrCreate`) : il existe déjà
  (`DeleteMassTest` corrigé).
- **Saisie** : `PUT /api/masses/{mass}/animators` (`SetMassAnimatorsAction`, `SetMassAnimatorsRequest`), `{ member_ids }`,
  la liste **complète** (`[]` retire tout), synchronisée dans une transaction après le verrou de la messe
  (`findByIdForUpdate`) ; idempotente, `insertOrIgnore` sous l'index unique. **Secrétaire et Admin**
  (`MassPolicy::assignAnimators`, avec la classe : 403 avant tout 404 ; contrôlée aussi par la FormRequest). Seuls les
  membres de la liste de saisie des présences (actifs et en attente, sans le compte administrateur originel) : un autre
  identifiant donne un 422 sur `member_ids` (« Membre inconnu : 12. ») et rien n'est écrit. 20 au plus, distincts. Les
  autres rôles de messe ne sont pas touchés. Réponse : la messe composée.
- **Lecture** : la messe composée (`GET /api/masses/{mass}` et les réponses de la composition, `findWithComposition`)
  renvoie `animators` : `[{id, first_name, last_name}]`, triés par nom puis prénom (`MemberSortKey`) ; la relation
  `Mass::animationAssignments` (affectations du rôle « Animation ») est chargée avec les prénoms, sans requête par
  animateur. La liste des messes ne renvoie pas `animators`. Une **duplication** (KAN-24) ne recopie pas les animateurs :
  la copie est une autre messe, à une autre date.
- **Top 3** : `GET /api/rankings/animation` (`GetAnimationRankingAction`, `RankingRepository::animationTotals`) : messes
  animées par chaque membre, datées du 1er janvier 2023 au **jour en cours de la chorale** (`ChoirTime::today`, une messe
  à venir ne compte pas encore). La colonne est comparée directement (`>=` le début, `<` le lendemain du jour : un index
  sur `date` reste utilisable, et SQLite range la date avec une heure). Mêmes membres, même départage,
  même format (`RankingResource`) et même porte que le Top 7 ; `meta.limit` vaut 3.
- Requêtes Bruno `masses/animators` et `rankings/animation`.
- **Vérifié** : `MassAnimatorsTest` (19 tests : saisie et réponse, remplacement, liste vide, idempotence, autres rôles et
  autres messes intacts, compte en attente accepté et compte originel refusé, animateur sorti de la liste retiré sans erreur, membre inconnu, listes invalides, messe
  inconnue, rôle recréé, index unique, verrou sous PostgreSQL, lecture par un membre, liste des messes, duplication,
  droits), `AnimationMassRoleMigrationTest` (5 tests : rôle créé une fois, rôle existant gardé, arrêt sur des noms en
  double et sur des affectations en double, nom unique), `AnimationRankingTest` (10 tests : ordre et limite de 3, format, seul le rôle « Animation » compte, classement
  vide, égalité sur la 3e place, période au jour de la chorale, compte originel, saisie depuis la composition, nombre de
  requêtes constant, droits), suite complète sous SQLite (1225 réussis, 5 ignorés) et sous PostgreSQL (1230 réussis),
  `pint --test`. Base de dev migrée (index du nom posé à la main après la revue : la première version de la migration y
  avait déjà été jouée).

## Conventions de nommage

- **Actions** : verbe + nom + suffixe `Action` → `CreateSongAction`, `CheckInMemberAction`, `GeneratePptxAction`
- **DTOs** : nom + DTO → `CheckInDTO`, `CreateSongDTO`
- **Repositories** : nom + Repository → `SongRepository`, `EventRepository`
- **Policies** : nom + Policy → `SongPolicy`, `EventPolicy`
- **Resources** : nom + Resource → `SongResource`, `UserResource`

---

## Déploiement (préprod Railway)

Le service `kantica-back` du projet Railway `kantica` (environnement `preprod`) se construit avec
`Dockerfile.railway`, pas avec le `Dockerfile` racine (réservé au docker-compose local), et reçoit chaque commit de
`develop` par la CI (voir « Déploiement automatique »).

- Un seul conteneur : nginx, PHP-FPM et le worker `queue:work`, lancés par supervisord (`docker/railway/`). Le
  worker reste dans le conteneur du web parce qu'ils partagent les fichiers d'import (disque `local`).
- À chaque démarrage, `docker/railway/entrypoint.sh` lance `php artisan app:deploy` (migrations et données de
  référence) puis `php artisan optimize`. Un échec arrête le déploiement.
- Un volume est monté sur `storage/app` (photos des membres, fichiers d'import).
- Variables à définir sur le service : `APP_KEY`, `APP_URL` (domaine public du back), `DB_*`, et
  `SUPER_ADMIN_MAIL` / `SUPER_ADMIN_PASSWORD` tant qu'aucun admin n'existe.
- `KANTICA_FRONT_URL` : adresse publique du front, sans barre finale (`https://kantica-front-preprod.up.railway.app`,
  définie depuis le 5 décembre 2026) ; les liens des mails qui s'ouvrent dans l'application y mènent (mot de passe oublié,
  KAN-85). Sans elle, ils mènent au serveur Vite local (`http://localhost:5173`). **Changer une variable** : voir « Source
  des services et incident du 5 décembre 2026 ».
- Les mails partent dans les logs (`MAIL_MAILER=log`) tant qu'aucun SMTP n'est configuré, liens de réinitialisation du mot de passe
  compris (KAN-85).
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` (KAN-2) : clés de la connexion par
  Google et par Facebook. Un fournisseur n'est proposé que si ses deux clés sont définies ; **elles le sont sur la préprod
  depuis le 10 décembre 2026** (collées par l'utilisateur) : les boutons y apparaissent. Les adresses de retour déclarées
  chez chaque fournisseur sont `{KANTICA_FRONT_URL}/auth/google/callback` et `/auth/facebook/callback`. Google est en
  mode « Testing » et l'application Meta n'est pas publiée : seuls les comptes inscrits chez eux s'y connectent. Voir
  « Connexion par Google et par Facebook (KAN-2) ».

Vérifié en local (image construite, migrations, compte admin, connexion, worker démarré). L'envoi réel de mails
et l'import de membres sur Railway ne sont pas vérifiés.

### Déploiement automatique

Chaque push sur `develop`, donc chaque PR fusionnée, déploie la préprod : workflow `.github/workflows/deploy.yml`
(« Deploy »), qui attend que la CI du même commit (`ci.yml` : `lint` et `tests`) soit verte. Une PR ouverte, un push
sur une autre branche ou une CI en échec ne déploient rien.

- **Pourquoi un workflow et non Railway** : l'application GitHub de Railway n'est pas installée sur l'organisation
  `cff-it` (constaté le 1er décembre 2026 : « Could not load branches » dans les réglages du service, aucune branche
  reliée à `preprod`). Railway n'est donc prévenu d'aucun push : chaque déploiement était lancé à la main, et `develop`
  avançait sans la préprod (11 PR de retard ce jour-là). L'installer demande l'accord d'un propriétaire de
  l'organisation ; il faudrait alors retirer ce workflow, sinon chaque commit serait déployé deux fois.
- Une fois la CI verte, le job envoie le commit avec la CLI Railway (`railway up`, version figée dans le workflow), puis
  attend que la préprod serve ce commit. Il échoue si la construction échoue, ou si l'ancienne version est encore en
  ligne après 10 minutes (une migration qui s'arrête au démarrage, par exemple) : **un workflow « Deploy » rouge sur
  `develop` veut dire que la préprod n'est pas à jour**.
- Une exécution à la fois, jamais interrompue : un push plus récent attend la fin du déploiement en cours, puis
  remplace ceux qui attendent derrière lui. Une CI annulée ne déploie rien : remplacée par un push plus récent, ce
  n'est pas un échec (le job de déploiement est ignoré, l'exécution du push suivant s'en charge) ; annulée alors que
  le commit est toujours le dernier de la branche, le workflow passe au rouge. Cas limite : GitHub ne garde qu'une
  exécution en attente, donc trois push rapprochés dont le dernier a une CI rouge laissent la préprod sur le premier,
  sans déployer le deuxième, pourtant vert ; l'exécution rouge du dernier le signale.
- `https://kantica-back-preprod.up.railway.app/version.txt` donne le commit en ligne (première ligne) et l'exécution
  du workflow qui l'a déployé (seconde ligne, différente à chaque relance : le contrôle compare les deux). Le fichier
  est écrit par le job dans `public/` : il n'est pas dans le dépôt.
- Secret de dépôt `RAILWAY_TOKEN` : jeton de projet Railway limité à l'environnement `preprod` (Project Settings >
  Tokens). Pour le remplacer : `gh secret set RAILWAY_TOKEN --repo cff-it/kantica-back`.
- `--no-gitignore` : `.gitignore` liste `/storage/`, dont les fichiers `.gitignore` de chaque dossier sont suivis ; sans
  l'option, ils ne partiraient pas. Un checkout de CI ne contient rien d'autre d'ignoré.
- Redéployer sans nouveau commit : relancer la dernière exécution du workflow « Deploy » sur `develop`.
- **Ne pas déplacer ce job dans `ci.yml`, et ne modifier `ci.yml` qu'en connaissance de cause** : l'action de revue
  Claude s'arrête sans rien publier, job vert, dès que le `ci.yml` de la PR diffère de celui de la branche par défaut
  (`main`) : « Workflow validation failed. The workflow file must exist and have identical content to the version on
  the repository's default branch ». Tant que `develop` et `main` n'ont pas le même `ci.yml`, aucune PR vers `develop`
  n'est relue. Constaté ici : `ci.yml` a différé du 28 novembre (PR 14) à la livraison du 29 novembre sur `main` ; la
  PR 23, ouverte entre les deux, n'a reçu aucune revue, et celle de la PR 24 a commencé une minute après la livraison.
  Un fichier de workflow à part n'a pas cet effet, et un workflow déclenché par `push` est lu dans le commit poussé :
  il fonctionne sur `develop` sans attendre `main`.

**Vérifié** (1er décembre 2026) :

- sur une branche d'essai sans PR : déploiement complet (CI attendue, envoi, préprod servant le commit poussé moins de
  3 minutes après le push) ; relance d'une exécution (elle redéploie, la seconde ligne de `/version.txt` passe de
  `/attempts/1` à `/attempts/2`) ; trois push rapprochés (celui remplacé pendant sa CI n'est pas déployé, sans échec ;
  le déploiement en cours va au bout, le suivant attend puis déploie) ; CI annulée à la main sur le dernier commit
  (workflow rouge, préprod inchangée) ; secret absent (« Invalid RAILWAY_TOKEN ») ;
- par de vraies fusions dans `develop` : celle de ce workflow (PR 37), puis une PR d'essai ajoutant un fichier dans
  `public/` (PR 38) : workflow vert, `/version.txt` égal au commit de fusion et fichier servi par la préprod moins de
  3 minutes après la fusion ; une PR ouverte ne lance que la CI. La PR qui porte cette note retire le fichier d'essai.

**Non vérifié** : un déploiement qui échoue au démarrage (migration qui s'arrête) et une CI rouge sur `develop` ;
l'attente de la CI n'a été essayée sur ces états que hors de GitHub (CI en échec réelle d'une branche d'essai, états
simulés).

### Source des services et incident du 5 décembre 2026

- **Piège** : jusqu'au 5 décembre 2026, les deux services de la préprod (back et front) avaient pour source leur dépôt
  GitHub, sans branche, donc `main`, la branche par défaut. Railway ne construisait rien de lui-même (aucun push ne lui
  parvient, voir plus haut), mais **un changement de variable** relance le service depuis cette source : il construisait
  `main` au lieu de redéployer la dernière version envoyée par le workflow.
- **Incident** : le 5 décembre 2026 vers 1 h 20 (heure d'Antananarivo), `KANTICA_FRONT_URL` a été définie sur le back.
  Railway a construit `main` (code de la PR #25, antérieur aux lots 5 à 7), resté en ligne environ 45 s. Son `app:deploy` a
  recréé le rôle `secretaire` (renommé par KAN-113) et les voix S1, S2, A1, A2, T1, T2, B1 et B2 (retirées par KAN-116),
  sans compte ni fiche. Rien d'autre :
  - pupitres et admin originel : l'ancienne étape leur écrit les mêmes valeurs que l'actuelle ;
  - migrations : `main` n'en a aucune que `develop` n'ait déjà jouée ;
  - aucune tâche de file traitée, aucune autre requête que celles de la vérification.

  La dernière version (`8c02b2b`) a été remise en ligne en relançant le dernier déploiement envoyé par la CLI.
- **Réparation** : migration `2026_12_05_000100_remove_rows_recreated_by_old_deploy`, jouée au déploiement qui suit sa
  fusion :
  - les comptes du rôle `secretaire` passent à `bureau`, sans doublon, puis le rôle part avec ses permissions (règle de la
    migration de KAN-113, `2026_12_04_000001`) ;
  - les voix S1 à B2 qu'aucune fiche ne porte sont retirées (règle de KAN-116, `2026_12_04_000004`), et seulement ces noms,
    ceux que l'ancien code crée : un type ajouté par l'admin depuis reste, quel que soit son nom ;
  - sur une base qui n'a pas connu l'incident, elle ne change rien ; son `down()` ne recrée rien.
- **Correction** : la source GitHub des deux services a été débranchée le 5 décembre 2026, dans le tableau de bord
  (réglages du service, « Source » ; aucun outil du connecteur Railway ne le fait) : seul le workflow déploie.
- **Vérifié** :
  - `OldDeployRowsMigrationTest` (5 tests : lignes de l'ancien déploiement retirées, base revenue à son état d'avant, droits
    des rôles compris ; voix portée par une fiche et type ajouté par l'admin gardés ; comptes de `secretaire` passés à
    `bureau`, avec ses droits ; rien de changé sans l'incident ; retour arrière sans effet), sous SQLite et PostgreSQL, avec
    `BureauRoleMigrationTest`, `VoiceTypesMigrationTest`, `DeployCommandTest` et `SyncPermissionsTest` ;
  - suite complète sous SQLite (1912 réussis, 17 ignorés : verrous de PostgreSQL), `vendor/bin/pint --test` ;
  - après le débranchement, les deux services toujours en ligne, sur leur dernière version (`/version.txt`), puis
    déployés par le workflow sans source branchée (front `43c015d`, back `9e9198f`) ;
  - la préprod après la fusion (déploiement de `9e9198f`, 5 décembre 2026) : migration jouée (« DONE » dans le journal
    de Railway), puis données de référence sans rien recréer (« 0 créé(s) ou mis à jour ») ; écran « Types de voix »
    revenu aux trois types de départ de chaque pupitre, sans S1 à B2. Aucun écran ne liste les rôles de la base (le
    tableau des droits suit `RoleName`) : le retrait de `secretaire` n'est vu que par la migration jouée.
- **Changement de variable depuis le débranchement, vérifié le 10 décembre 2026** : les quatre clés de KAN-2, collées
  dans l'éditeur brut des variables du back, puis « Deploy ». Railway a relancé le dernier déploiement envoyé par le
  workflow (raison « redeploy », en ligne en quinze secondes, sans construction) : `/version.txt` est resté égal au
  dernier commit de `develop`, et son journal porte « Nothing to migrate » et des données de référence à « 0 créé(s) ou
  mis à jour ». La consigne reste : après un tel changement, comparer `/version.txt` au dernier commit de `develop` ;
  s'il diffère, relancer la dernière exécution du workflow « Deploy ».

## Dépendances (Composer)

- Correctifs de sécurité du 30 novembre 2026 : `composer audit --locked` relevait 58 alertes sur 13 paquets (Laravel,
  Symfony, Guzzle, CommonMark, Flysystem, Scramble, PHPUnit), aucune ensuite. Mise à jour par `composer update` de ces
  paquets avec `--with-all-dependencies`, dans le conteneur `kantica-back-app` (PHP 8.4, comme la CI et les images),
  **sans changer de version majeure** : Laravel 13.44, Symfony 8.2, Guzzle 7.17, psr7 2.13.
- Laravel 13.44 accepte aussi Guzzle 8 (avec psr7 3, promises 3, uri-template 2), brick/math 1.0 et hamcrest 3 (Mockery) :
  un `composer update` sans contrainte les prendrait. Ils ont été gardés à leur version majeure par des contraintes
  temporaires, absentes de `composer.json` : y passer est une décision à part. Commande exacte (les `--with` sont à
  reprendre tant que cette décision n'est pas prise) :

  ```bash
  docker exec kantica-back-app composer update laravel/framework symfony/http-foundation symfony/http-kernel \
    symfony/routing symfony/mailer symfony/mime symfony/polyfill-intl-idn guzzlehttp/guzzle guzzlehttp/psr7 \
    league/commonmark league/flysystem dedoc/scramble phpunit/phpunit --with-all-dependencies \
    --with 'guzzlehttp/guzzle:^7.15.2' --with 'guzzlehttp/psr7:^2.12.3' --with 'guzzlehttp/promises:^2.0' \
    --with 'guzzlehttp/uri-template:^1.0' --with 'brick/math:^0.14' --with 'hamcrest/hamcrest-php:^2.0'
  ```
- PHPUnit 12.5.45 tire `sebastian/comparator` 7.1.8, qui compare les clés quand un tableau passé à
  `assertEqualsCanonicalizing` n'est pas une liste : après `unique()` ou `filter()`, ajouter `->values()`
  (`EventReferenceSeederTest` échouait sans).
- **Vérifié** : audit vide, `pint --test`, suite complète sous SQLite et PostgreSQL, doc d'API (Scramble 0.13.55)
  régénérée et comparée à l'ancienne (mêmes routes et schémas, types plus précis). **Non vérifié** : la préprod Railway.

## Style de code (Laravel Pint)

Le style est vérifié en CI par `vendor/bin/pint --test` (job `lint` de `.github/workflows/ci.yml`).
La configuration est dans `pint.json` : preset `laravel` + les ajustements ci-dessous.

- **Avant chaque commit** : lancer `vendor/bin/pint` (corrige) ou `vendor/bin/pint --test` (vérifie seulement).
- Ne pas modifier `pint.json` pour faire passer un fichier : corriger le code.

### Règles propres au projet (écarts au preset Laravel)

| Règle | Convention | Exemple |
|---|---|---|
| Alignement `=>` et `=` | Libre : l'alignement manuel est conservé, Pint n'y touche pas | `'title'  => $dto->title,` |
| Virgule finale sur une ligne | Autorisée (et recommandée) | `[1, 2, 3,]` |
| Espace après la virgule finale | Aucun | `['--force' => true,]` |
| Opérateur `!` | Pas d'espace après | `if (!$user)` |
| Instanciation | Toujours avec parenthèses | `new MailMessage()` |
| Concaténation `.` | Sans espaces | `$a.$b` |

### Règles du preset Laravel appliquées (à respecter)

- Imports triés par ordre alphabétique, aucun import inutilisé.
- Pas de nom de classe complet dans le code (`\Foo\Bar::class`) : ajouter un `use`.
- Appels chaînés sur plusieurs lignes : indentés de 4 espaces par rapport à la ligne de départ.

```php
return $this->belongsToMany(Libretto::class, 'song_libretti')
    ->withPivot('position')
    ->orderByPivot('position');
```

- Closure multi-lignes passée en argument : un argument par ligne.

```php
'subscriptions' => $this->whenLoaded(
    'subscriptions',
    fn () => $this->subscriptions->map(fn ($s) => [
        'user_id'  => $s->user_id,
        'has_paid' => $s->has_paid,
    ]),
),
```

---

## Principes SOLID appliqués

- **S** — chaque Action a une seule responsabilité
- **O** — étendre via de nouvelles Actions, ne pas modifier les existantes
- **L** — les DTOs sont substituables
- **I** — pas d'interfaces imposées inutilement
- **D** — injection de dépendances via le container Laravel
