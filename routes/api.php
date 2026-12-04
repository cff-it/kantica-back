<?php

use App\Http\Controllers\AttendanceHistoryController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChoirSettingsController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\LibrettoController;
use App\Http\Controllers\LiturgicalDayController;
use App\Http\Controllers\MassController;
use App\Http\Controllers\MassSettingController;
use App\Http\Controllers\MassStructureController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\PublicMassController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\SongCategoryController;
use App\Http\Controllers\SongController;
use App\Http\Controllers\SongScoreController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImportController;
use App\Models\ChoirSetting;
use App\Models\Event;
use App\Models\Libretto;
use App\Models\Mass;
use App\Models\MassPartType;
use App\Models\MassSetting;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Choralis Back
|--------------------------------------------------------------------------
*/

// ── Authentification ────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');

// ── Programme public d'une messe (KAN-11) ───────────────────────────────
// Sans connexion, par l'UUID de l'adresse de la messe (KAN-105 ; autre forme : 404), limité à 60 appels par minute et par
// adresse. UUID inconnu : 404 ; brouillon : 404 avec le code `MASS_NOT_PUBLISHED`, sans rien de la messe. Un ancien lien de
// partage (KAN-11, jeton de 32 caractères alphanumériques) donne l'UUID de la messe, pour aller à sa nouvelle adresse
Route::prefix('public/masses')
    ->middleware('throttle:60,1')
    ->where(['uuid' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}', 'token' => '[A-Za-z0-9]{32}', 'part' => '[0-9]{1,18}',])
    ->group(function () {
        Route::get('/{uuid}', [PublicMassController::class, 'show']);
        Route::get('/{uuid}/parts/{part}', [PublicMassController::class, 'lyrics']);
        Route::get('/{token}', [PublicMassController::class, 'legacy']);
    });

// ── Partition d'un chant (KAN-100) ─────────────────────────────────────
// Ouverte dans un nouvel onglet, qui n'envoie pas le jeton : l'adresse est signée, relative (valable derrière le proxy du
// front) et de courte durée, émise par les réponses du répertoire et de la fiche (SongScoreUrl). Limitée à 60 ouvertures
// par minute et par adresse
Route::get('/scores/{score}/file', [SongScoreController::class, 'file'])
    ->where('score', '[0-9]{1,18}')
    ->middleware(['signed:relative', 'throttle:60,1',])
    ->name('scores.file');

// Lien signé envoyé par email : ouvert sans token. `{user}` est l'UUID du compte depuis KAN-113 (traduit en identifiant
// par `Route::bind`, puis le compte est chargé par la liaison implicite)
Route::get('/email/verify/{user}/{hash}', [EmailVerificationController::class, 'verify'])
    ->whereUuid('user')
    ->middleware(['signed', 'throttle:6,1',])
    ->name('verification.verify');

// ── Routes accessibles aux comptes en attente de validation ────────────
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1');

    // Fiche de recensement de l'utilisateur courant (aucun identifiant dans l'URL)
    Route::get('/me/profile', [MemberProfileController::class, 'show']);
    Route::put('/me/profile', [MemberProfileController::class, 'update']);
});

// ── Routes réservées aux comptes validés ───────────────────────────────
Route::middleware(['auth:sanctum', 'account.active',])->group(function () {

    // ── Fiches de recensement des membres (Bureau et Admin) ─────────
    // `{member}` est l'UUID du compte (KAN-113), traduit en identifiant avant le contrôleur (`Route::bind`,
    // AppServiceProvider) ; une autre forme, le numéro compris, donne un 404. Chaque route contrôle le rôle avec la classe :
    // 403 avant tout 404. La contrainte garde aussi `/members/export` (KAN-30) hors de la fiche
    Route::get('/members', [MemberController::class, 'index'])
        ->can('viewAny', UserProfile::class);
    // Ajout d'un membre (KAN-89) : compte actif créé par le bureau ou l'admin, qui reçoit un mail d'invitation
    Route::post('/members', [MemberController::class, 'store'])
        ->can('create', UserProfile::class);
    Route::get('/members/{member}', [MemberController::class, 'show'])
        ->whereUuid('member')
        ->can('view', UserProfile::class);
    Route::put('/members/{member}', [MemberController::class, 'update'])
        ->whereUuid('member')
        ->can('update', UserProfile::class);
    // Attribution de la voix seule (KAN-34, US-10) : la fiche complète n'est pas demandée
    Route::put('/members/{member}/voice', [MemberController::class, 'assignVoice'])
        ->whereUuid('member')
        ->can('update', UserProfile::class);

    // ── Validation des membres ──────────────────────────────────────────
    // Policy appelée avec la classe (KAN-113) : le refus 403 passe avant tout 404, comme les autres routes des membres
    Route::post('/members/{member}/validate', [MemberController::class, 'validateAccount'])
        ->whereUuid('member')
        ->can('validate', User::class);

    // ── Export de la liste des membres (Bureau et Admin) ────────────
    Route::get('/members/export', [MemberController::class, 'export'])
        ->can('export', User::class);

    // ── Répertoire chants ───────────────────────────────────────────────
    // Catégories de chants (KAN-95, anciens thèmes liturgiques de KAN-23) : lecture pour les trois rôles (formulaire,
    // filtres du répertoire), ajout, modification et suppression par l'admin (écran « Catégories »). Chaque route contrôle
    // le rôle avec la classe : 403 avant tout 404. `{category}` limité à 18 chiffres, comme `{song}`
    Route::prefix('song-categories')->where(['category' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [SongCategoryController::class, 'index'])
            ->can('viewAny', SongCategory::class);
        Route::post('/', [SongCategoryController::class, 'store'])
            ->can('create', SongCategory::class);
        Route::put('/{category}', [SongCategoryController::class, 'update'])
            ->can('update', SongCategory::class);
        Route::delete('/{category}', [SongCategoryController::class, 'destroy'])
            ->can('delete', SongCategory::class);
    });

    // Livrets (KAN-96) : lecture pour les trois rôles (formulaire d'un chant, choix d'un livret au-dessus du répertoire),
    // ajout, modification et suppression par l'admin (écran « Livrets »). Chaque route contrôle le rôle avec la classe :
    // 403 avant tout 404. `{libretto}` limité à 18 chiffres, comme `{song}`
    Route::prefix('libretti')->where(['libretto' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [LibrettoController::class, 'index'])
            ->can('viewAny', Libretto::class);
        Route::post('/', [LibrettoController::class, 'store'])
            ->can('create', Libretto::class);
        Route::put('/{libretto}', [LibrettoController::class, 'update'])
            ->can('update', Libretto::class);
        Route::delete('/{libretto}', [LibrettoController::class, 'destroy'])
            ->can('delete', Libretto::class);
    });

    // Messes chantées (KAN-99) : lecture pour les trois rôles (formulaire d'un chant, filtre du répertoire, fiche), ajout,
    // modification et suppression par l'admin (écran « Messes chantées »). Chaque route contrôle le rôle avec la classe :
    // 403 avant tout 404. `{massSetting}` limité à 18 chiffres, comme `{song}`
    Route::prefix('mass-settings')->where(['massSetting' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [MassSettingController::class, 'index'])
            ->can('viewAny', MassSetting::class);
        Route::post('/', [MassSettingController::class, 'store'])
            ->can('create', MassSetting::class);
        Route::get('/{massSetting}', [MassSettingController::class, 'show'])
            ->can('viewAny', MassSetting::class);
        Route::put('/{massSetting}', [MassSettingController::class, 'update'])
            ->can('update', MassSetting::class);
        Route::delete('/{massSetting}', [MassSettingController::class, 'destroy'])
            ->can('delete', MassSetting::class);
    });

    // `{song}` : 18 chiffres au plus, sous PHP_INT_MAX, pour toutes les routes du groupe. Un identifiant non numérique ou
    // trop grand donne un 404, au lieu d'une erreur 500 sur le paramètre `int $song` du contrôleur (`whereNumber`
    // laissait passer les nombres trop grands)
    Route::prefix('songs')->where(['song' => '[0-9]{1,18}',])->group(function () {
        // Répertoire (KAN-18, US-04) : `?search=` (titre ou auteur) et `?page=`
        Route::get('/', [SongController::class, 'index'])
            ->can('viewAny', Song::class);
        // Chaque route contrôle le rôle elle-même, avec la classe (403 avant tout 404) : lecture pour les trois rôles,
        // ajout, modification et suppression pour l'admin (KAN-13). Avant, tout compte validé pouvait écrire. Les
        // FormRequests le vérifient aussi (UpdateSongRequest avec le cantique, lu grâce à la contrainte de `{song}`)
        Route::post('/', [SongController::class, 'store'])
            ->can('create', Song::class);
        // Libellés des strophes « autre » déjà utilisés (KAN-97), pour le formulaire : admin, comme la saisie d'un chant.
        // Le segment fixe ne peut pas être pris pour `{song}`, limité à des chiffres
        Route::get('/section-labels', [SongController::class, 'sectionLabels'])
            ->can('update', Song::class);
        // Un cantique se lit avec le même droit que la liste : un compte sans rôle reçoit un 403, avant tout 404
        Route::get('/{song}', [SongController::class, 'show'])
            ->can('viewAny', Song::class);
        Route::put('/{song}', [SongController::class, 'update'])
            ->can('update', Song::class);
        // Partitions (KAN-100) : dépôt, masquage et retrait par l'admin. `{score}` limité à 18 chiffres
        Route::post('/{song}/scores', [SongScoreController::class, 'store'])
            ->can('update', Song::class);
        Route::patch('/{song}/scores/{score}', [SongScoreController::class, 'update'])
            ->where('score', '[0-9]{1,18}')
            ->can('update', Song::class);
        Route::delete('/{song}/scores/{score}', [SongScoreController::class, 'destroy'])
            ->where('score', '[0-9]{1,18}')
            ->can('delete', Song::class);
        Route::delete('/{song}', [SongController::class, 'destroy'])
            ->can('delete', Song::class);
    });

    // ── Structure des messes ────────────────────────────────────────────
    // Structure de la chorale (KAN-107) : ses éléments dans l'ordre, lus par les trois rôles, réglés par l'admin et le
    // bureau (« Réglages des messes »), la liste complète d'un coup. Une nouvelle messe en recopie les éléments
    Route::get('/mass-structure', [MassStructureController::class, 'index'])
        ->can('viewAny', MassPartType::class);
    Route::put('/mass-structure', [MassStructureController::class, 'update'])
        ->can('update', MassPartType::class);

    // ── Réglages de la chorale ──────────────────────────────────────────
    // Heure habituelle des messes (KAN-106), proposée à la création d'une messe : lue par les trois rôles, réglée par l'admin
    // et le bureau (« Réglages des messes »). Seules les clés envoyées changent
    Route::get('/choir-settings', [ChoirSettingsController::class, 'show'])
        ->can('viewAny', ChoirSetting::class);
    Route::patch('/choir-settings', [ChoirSettingsController::class, 'update'])
        ->can('update', ChoirSetting::class);

    // ── Jour liturgique ─────────────────────────────────────────────────
    // Nom du jour selon l'AELF (KAN-109), proposé par « Nouvelle messe » : les trois rôles. `?is_sunday_mass=1` pour une
    // messe dominicale du samedi (le dimanche). Une autre forme de date donne un 404
    // Chaque date nouvelle appelle l'AELF (jusqu'à 6 s) : 30 appels par minute et par compte, en tout, pour les routes qui
    // l'appellent (compteur commun « aelf » : jour liturgique, lectures, création, duplication et modification d'une messe ;
    // revue de la PR)
    Route::get('/liturgical-days/{date}', [LiturgicalDayController::class, 'show'])
        ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')
        ->middleware('throttle:30,1,aelf')
        ->can('viewAny', Mass::class);

    // ── Liturgie messes ─────────────────────────────────────────────────
    // Messes (KAN-21, US-16) : lecture, création et modification pour les trois rôles (MassPolicy) ; suppression par le
    // créateur de la messe ou l'admin, contrôlée avec la messe par DeleteMassRequest. Chaque route contrôle le rôle avec la
    // classe : 403 avant tout 404. Avant KAN-21, aucune route des messes ne contrôlait le rôle. `{mass}` est l'UUID de la messe
    // (KAN-105), traduit en identifiant avant le contrôleur (`Route::bind`, AppServiceProvider) ; `{part}` est limité à 18
    // chiffres, comme `{song}`. Une autre forme donne un 404
    Route::prefix('masses')->where(['mass' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}', 'part' => '[0-9]{1,18}',])->group(function () {
        // `?period=upcoming|past` (« À venir » par défaut) et `?page=`
        Route::get('/', [MassController::class, 'index'])
            ->can('viewAny', Mass::class);
        // Création et duplication récupèrent les lectures du jour (KAN-109) : même compteur que le jour liturgique
        Route::post('/', [MassController::class, 'store'])
            ->middleware('throttle:30,1,aelf')
            ->can('create', Mass::class);
        // Duplication (KAN-24) : une nouvelle messe, copie de la composition de `{mass}`
        Route::post('/{mass}/duplicate', [MassController::class, 'duplicate'])
            ->middleware('throttle:30,1,aelf')
            ->can('create', Mass::class);
        // Lectures du jour (KAN-109) : récupérées de l'AELF et copiées dans les éléments, comme une modification de la messe ;
        // même compteur que le jour liturgique
        Route::post('/{mass}/readings', [MassController::class, 'readings'])
            ->middleware('throttle:30,1,aelf')
            ->can('update', Mass::class);
        Route::get('/{mass}', [MassController::class, 'show'])
            ->can('view', Mass::class);
        // Un changement de jour des lectures les récupère de nouveau (KAN-109) : même compteur que le jour liturgique
        Route::put('/{mass}', [MassController::class, 'update'])
            ->middleware('throttle:30,1,aelf')
            ->can('update', Mass::class);
        Route::delete('/{mass}', [MassController::class, 'destroy'])
            ->can('viewAny', Mass::class);
        // Composition (KAN-7, KAN-17) : un cantique par partie, puis l'ordre de chant de ses sections ; chaque réponse est
        // la messe composée. Une partie d'une autre messe donne un 404
        // Éléments de la messe (KAN-107) : ajout (en dernier), libellé et texte, retrait, ordre (liste complète) ; chaque
        // réponse est la messe composée. `/parts/order` ne se confond pas avec `/parts/{part}` (18 chiffres)
        Route::post('/{mass}/parts', [MassController::class, 'addPart'])
            ->can('update', Mass::class);
        Route::put('/{mass}/parts/order', [MassController::class, 'setPartOrder'])
            ->can('update', Mass::class);
        Route::put('/{mass}/parts/{part}', [MassController::class, 'updatePart'])
            ->can('update', Mass::class);
        Route::delete('/{mass}/parts/{part}', [MassController::class, 'removePart'])
            ->can('update', Mass::class);
        Route::put('/{mass}/parts/{part}/song', [MassController::class, 'assignSong'])
            ->can('update', Mass::class);
        Route::delete('/{mass}/parts/{part}/song', [MassController::class, 'removeSong'])
            ->can('update', Mass::class);
        Route::put('/{mass}/parts/{part}/sections', [MassController::class, 'setSectionOrder'])
            ->can('update', Mass::class);
        // Animateurs (KAN-26) : le bureau et l'admin choisissent les membres qui animent la messe (rôle de messe
        // « Animation ») ; la réponse est la messe composée
        Route::put('/{mass}/animators', [MassController::class, 'setAnimators'])
            ->can('assignAnimators', Mass::class);
        // Statut du programme (KAN-110) : brouillon ou prêt, par toute personne qui peut modifier la messe. Il remplace le
        // partage de KAN-11 (`POST` et `DELETE /{mass}/publish`, retirés) : un programme prêt est lisible par son lien
        Route::put('/{mass}/status', [MassController::class, 'setStatus'])
            ->can('update', Mass::class);
        // Programme (KAN-5) et PPTX (KAN-19) : lecture seule, tout membre validé
        Route::get('/{mass}/program', [MassController::class, 'program'])
            ->can('view', Mass::class);
        Route::get('/{mass}/pptx', [MassController::class, 'generatePptx'])
            ->can('view', Mass::class);
    });

    // ── Membres & rôles ─────────────────────────────────────────────────
    Route::prefix('users')->group(function () {
        // Import Excel (KAN-31) : déclaré avant `/{user}` ; réservé à l'admin et au bureau
        Route::prefix('import')->middleware('can:import,'.User::class)->group(function () {
            Route::get('/template', [UserImportController::class, 'template']);
            Route::post('/preview', [UserImportController::class, 'preview']);
            Route::post('/', [UserImportController::class, 'import']);
            // Historique : l'admin voit tous les imports, le bureau les siens
            Route::get('/', [UserImportController::class, 'index']);
            // Détail et suivi d'un import en tâche de fond : réservé à celui qui l'a lancé et à l'admin (UserImportPolicy)
            Route::get('/{userImport}', [UserImportController::class, 'show'])
                ->whereNumber('userImport')
                ->middleware('can:view,userImport');
        });

        // Réservées à l'admin (KAN-35) : « Gestion des rôles » et comptes. `{user}` est l'UUID du compte (KAN-113), traduit
        // en identifiant avant le contrôleur ; Policy appelée avec la classe : le refus 403 passe avant tout 404
        Route::get('/', [UserController::class, 'index'])
            ->can('viewAny', User::class);
        Route::post('/', [UserController::class, 'store'])
            ->can('create', User::class);
        Route::get('/{user}', [UserController::class, 'show'])
            ->whereUuid('user')
            ->can('viewAny', User::class);
        // Un seul rôle par compte : remplace l'ancien POST /{user}/roles, qui ajoutait un rôle sans retirer les autres
        Route::put('/{user}/role', [UserController::class, 'assignRole'])
            ->whereUuid('user')
            ->can('assignRole', User::class);
    });

    // ── Événements ──────────────────────────────────────────────────────
    Route::prefix('events')->group(function () {
        Route::get('/', [EventController::class, 'index']);
        // Création (KAN-12, « Nouvel événement ») : Bureau et Admin, Policy appelée avec la classe (403 avant tout)
        Route::post('/', [EventController::class, 'store'])->can('create', Event::class);
        // Choix de l'événement des présences (KAN-12) : à déclarer avant `/{event}`, qui n'a pas de contrainte numérique
        // et prendrait « attendance-overview » pour un identifiant
        Route::get('/attendance-overview', [EventController::class, 'attendanceOverview'])
            ->can('manageAttendances', Event::class);
        Route::get('/{event}', [EventController::class, 'show']);
        Route::post('/{event}/subscribe', [EventController::class, 'subscribe']);
        Route::post('/{event}/check-in', [EventController::class, 'checkIn']);
        // Saisie des présences (KAN-12, US-11) : Bureau et Admin. Policy appelée avec la classe, sans événement : le
        // refus 403 passe avant tout 404 ; `{event}` limité à 18 chiffres (sous PHP_INT_MAX), comme `{song}`
        Route::get('/{event}/attendances', [EventController::class, 'attendances'])
            ->where('event', '[0-9]{1,18}')
            ->can('manageAttendances', Event::class);
        Route::put('/{event}/attendances', [EventController::class, 'recordAttendances'])
            ->where('event', '[0-9]{1,18}')
            ->can('manageAttendances', Event::class);
    });

    // ── Historique de présence (KAN-22) ─────────────────────────────────
    // Celui du compte connecté seulement : aucun identifiant de membre dans l'adresse. `?page=`
    Route::get('/me/attendances', [AttendanceHistoryController::class, 'index']);

    // ── Préférences (KAN-103) ───────────────────────────────────────────
    // Celles du compte connecté : informations de la liste du répertoire, thème, taille du texte des paroles
    Route::get('/me/preferences', [PreferencesController::class, 'show']);
    Route::patch('/me/preferences', [PreferencesController::class, 'update']);

    // ── Classements (KAN-3, KAN-26) ─────────────────────────────────────
    // Lecture seule pour les trois rôles (porte `view-rankings`, RankingPolicy) : 403 pour un compte sans rôle
    Route::prefix('rankings')->middleware('can:view-rankings')->group(function () {
        // Top 7 de la présence (US-13), depuis le 1er janvier 2023
        Route::get('/attendance', [RankingController::class, 'attendance']);
        // Top 3 de l'animation (KAN-26, US-14) : messes animées depuis le 1er janvier 2023
        Route::get('/animation', [RankingController::class, 'animation']);
    });

    // ── Paiements ───────────────────────────────────────────────────────
    Route::prefix('events/{event}/payments')->group(function () {
        Route::get('/', [PaymentController::class, 'index']);
        Route::get('/users', [PaymentController::class, 'userPayments']);
        Route::post('/record', [PaymentController::class, 'record']);
    });
});
