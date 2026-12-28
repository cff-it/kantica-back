<?php

use App\Enums\RoleName;
use App\Enums\SocialProvider;
use App\Http\Controllers\AttendanceHistoryController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChoirSettingsController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\DocumentCategoryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventDuesController;
use App\Http\Controllers\EventHistoryController;
use App\Http\Controllers\EventSubscriptionController;
use App\Http\Controllers\EventTypeController;
use App\Http\Controllers\ExternalController;
use App\Http\Controllers\LibrettoController;
use App\Http\Controllers\LiturgicalDayController;
use App\Http\Controllers\MassController;
use App\Http\Controllers\MassSettingController;
use App\Http\Controllers\MassSlideController;
use App\Http\Controllers\MassSlideImageController;
use App\Http\Controllers\MassStructureController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberProfileController;
use App\Http\Controllers\MyDuesController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\PublicMassController;
use App\Http\Controllers\RankingController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SocialAccountController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\SongCategoryController;
use App\Http\Controllers\SongController;
use App\Http\Controllers\SongScoreController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImportController;
use App\Http\Controllers\VoiceTypeController;
use App\Models\ChoirSetting;
use App\Models\Document;
use App\Models\Event;
use App\Models\External;
use App\Models\Libretto;
use App\Models\Mass;
use App\Models\MassPartType;
use App\Models\MassSetting;
use App\Models\Song;
use App\Models\SongCategory;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\Voice;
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

// ── Connexion par Google ou Facebook (KAN-2) ────────────────────────────
// Sans connexion. Flux « code d'autorisation » par redirection de la page : l'écran demande l'adresse du fournisseur
// (`redirect`), y envoie le navigateur, puis transmet le code et le `state` revenus sur le front (`callback`). Identité déjà
// liée : jeton de connexion. Sinon un ticket, avec lequel la personne crée son compte (`social/register`) ou lie le sien
// (`social/link`) : un compte existant n'est jamais lié sans elle. Un fournisseur sans clés répond 404 (code
// `SOCIAL_PROVIDER_DISABLED`), un autre nom 404 (contrainte). Chaque route a son compteur, comme le mot de passe oublié
Route::prefix('auth')->group(function () {
    Route::get('/providers', [SocialAuthController::class, 'providers'])->middleware('throttle:60,1,social-providers');
    Route::post('/social/register', [SocialAuthController::class, 'register'])->middleware('throttle:5,1,social-register');
    Route::post('/social/link', [SocialAuthController::class, 'link'])->middleware('throttle:10,1,social-link');
    Route::post('/{provider}/redirect', [SocialAuthController::class, 'redirect'])
        ->whereIn('provider', SocialProvider::values())
        ->middleware('throttle:30,1,social-redirect');
    Route::post('/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->whereIn('provider', SocialProvider::values())
        ->middleware('throttle:30,1,social-callback');
});

// ── Mot de passe oublié (KAN-85) ────────────────────────────────────────
// Sans connexion. La demande répond de même que l'adresse ait un compte ou non ; le lien du mail mène au front
// (`KANTICA_FRONT_URL`) et vaut 60 minutes. Chaque route a son compteur (préfixe du `throttle`) : sans lui, les routes
// publiques limitées au même nombre d'appels partageraient le leur, par adresse IP
Route::prefix('password')->group(function () {
    Route::post('/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1,password-forgot');
    Route::post('/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1,password-reset');
});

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

// ── PDF importé de la documentation ────────────────────────────────────
// Comme une partition : nouvel onglet sans jeton, adresse signée, relative et de courte durée (DocumentFileUrl)
Route::get('/documents/{document}/file', [DocumentController::class, 'file'])
    ->whereUuid('document')
    ->middleware(['signed:relative', 'throttle:60,1,document-file',])
    ->name('documents.file');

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

    // ── Fiches de recensement des membres (droit « gérer les membres », KAN-114) ─────────
    // `{member}` est l'UUID du compte (KAN-113), traduit en identifiant avant le contrôleur (`Route::bind`,
    // AppServiceProvider) ; une autre forme, le numéro compris, donne un 404. Chaque route contrôle le droit avec la classe :
    // 403 avant tout 404. La contrainte garde aussi `/members/export` (KAN-30) hors de la fiche
    // La liste s'ouvre aussi au droit « régler les messes », sans les coordonnées : on y choisit les animateurs d'une messe
    Route::get('/members', [MemberController::class, 'index'])
        ->can('viewAny', UserProfile::class);
    // Ajout d'un membre (KAN-89) : compte actif créé par qui gère les membres, qui reçoit un mail d'invitation
    Route::post('/members', [MemberController::class, 'store'])
        ->can('create', UserProfile::class);
    Route::get('/members/{member}', [MemberController::class, 'show'])
        ->whereUuid('member')
        ->can('view', UserProfile::class);
    Route::put('/members/{member}', [MemberController::class, 'update'])
        ->whereUuid('member')
        ->can('update', UserProfile::class);
    // Attribution du pupitre seul (KAN-34, US-10), et du type de voix (KAN-116) : la fiche complète n'est pas demandée
    Route::put('/members/{member}/voice', [MemberController::class, 'assignVoice'])
        ->whereUuid('member')
        ->can('update', UserProfile::class);

    // ── Types de voix de chaque pupitre (KAN-116) ───────────────────────
    // Lecture avec le droit « gérer les membres » (choix du type sur la fiche) ; ajout, renommage et suppression par l'admin
    // seul (décision du cadrage du lot 7, écran « Types de voix »). Chaque route contrôle le droit avec la classe : 403 avant
    // tout 404. `{voiceType}` limité à 18 chiffres, comme `{song}` : une liste de référence garde ses numéros
    Route::prefix('voice-types')->where(['voiceType' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [VoiceTypeController::class, 'index'])
            ->can('viewAny', Voice::class);
        Route::post('/', [VoiceTypeController::class, 'store'])
            ->can('manage', Voice::class);
        Route::put('/{voiceType}', [VoiceTypeController::class, 'update'])
            ->can('manage', Voice::class);
        Route::delete('/{voiceType}', [VoiceTypeController::class, 'destroy'])
            ->can('manage', Voice::class);
    });

    // ── Externes (KAN-115) ──────────────────────────────────────────────
    // Famille d'un membre, invités, musiciens : sans compte, sans mot de passe ni pupitre, gérés par qui gère les membres
    // (décision du cadrage du lot 7). Chaque route contrôle le droit avec la classe : 403 avant tout 404. `{external}` limité à
    // 18 chiffres, comme `{commission}`
    Route::prefix('externals')->where(['external' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [ExternalController::class, 'index'])
            ->can('viewAny', External::class);
        Route::post('/', [ExternalController::class, 'store'])
            ->can('create', External::class);
        Route::put('/{external}', [ExternalController::class, 'update'])
            ->can('update', External::class);
        Route::delete('/{external}', [ExternalController::class, 'destroy'])
            ->can('delete', External::class);
    });

    // ── Validation des membres ──────────────────────────────────────────
    // Policy appelée avec la classe (KAN-113) : le refus 403 passe avant tout 404, comme les autres routes des membres
    Route::post('/members/{member}/validate', [MemberController::class, 'validateAccount'])
        ->whereUuid('member')
        ->can('validate', User::class);

    // ── Export de la liste des membres (droit « gérer les membres ») ────────────
    Route::get('/members/export', [MemberController::class, 'export'])
        ->can('export', User::class);

    // ── Répertoire chants ───────────────────────────────────────────────
    // Catégories de chants (KAN-95, anciens thèmes liturgiques de KAN-23) : lecture pour les trois rôles (formulaire,
    // filtres du répertoire), ajout, modification et suppression avec le droit « gérer le répertoire » (KAN-114 ; avant,
    // l'admin ; écran « Catégories »). Chaque route contrôle le droit avec la classe : 403 avant tout 404. `{category}` limité
    // à 18 chiffres, comme `{song}`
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
    // ajout, modification et suppression avec le droit « gérer le répertoire » (écran « Livrets »). Chaque route contrôle le
    // droit avec la classe : 403 avant tout 404. `{libretto}` limité à 18 chiffres, comme `{song}`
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
    // modification et suppression avec le droit « gérer le répertoire » (écran « Messes chantées »). Chaque route contrôle
    // le droit avec la classe : 403 avant tout 404. `{massSetting}` limité à 18 chiffres, comme `{song}`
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
        // Chaque route contrôle le droit elle-même, avec la classe (403 avant tout 404) : lecture pour les trois rôles,
        // ajout, modification et suppression avec le droit « gérer le répertoire » (KAN-114 ; avant, l'admin, KAN-13). Les
        // FormRequests le vérifient aussi (UpdateSongRequest avec le cantique, lu grâce à la contrainte de `{song}`)
        Route::post('/', [SongController::class, 'store'])
            ->can('create', Song::class);
        // Libellés des strophes « autre » déjà utilisés (KAN-97), pour le formulaire : même droit que la saisie d'un chant.
        // Le segment fixe ne peut pas être pris pour `{song}`, limité à des chiffres
        Route::get('/section-labels', [SongController::class, 'sectionLabels'])
            ->can('update', Song::class);
        // Un cantique se lit avec le même droit que la liste : un compte sans rôle reçoit un 403, avant tout 404
        Route::get('/{song}', [SongController::class, 'show'])
            ->can('viewAny', Song::class);
        Route::put('/{song}', [SongController::class, 'update'])
            ->can('update', Song::class);
        // Partitions (KAN-100) : dépôt, masquage et retrait, droit « déposer des partitions » (KAN-114 ; avant, l'admin).
        // `{score}` limité à 18 chiffres
        Route::post('/{song}/scores', [SongScoreController::class, 'store'])
            ->can('manageScores', Song::class);
        Route::patch('/{song}/scores/{score}', [SongScoreController::class, 'update'])
            ->where('score', '[0-9]{1,18}')
            ->can('manageScores', Song::class);
        Route::delete('/{song}/scores/{score}', [SongScoreController::class, 'destroy'])
            ->where('score', '[0-9]{1,18}')
            ->can('manageScores', Song::class);
        Route::delete('/{song}', [SongController::class, 'destroy'])
            ->can('delete', Song::class);
    });

    // ── Structure des messes ────────────────────────────────────────────
    // Structure de la chorale (KAN-107) : ses éléments dans l'ordre, lus par les trois rôles, réglés avec le droit « régler
    // les messes » (KAN-114 ; avant, l'admin et le bureau ; « Réglages des messes »), la liste complète d'un coup. Une
    // nouvelle messe en recopie les éléments
    Route::get('/mass-structure', [MassStructureController::class, 'index'])
        ->can('viewAny', MassPartType::class);
    Route::put('/mass-structure', [MassStructureController::class, 'update'])
        ->can('update', MassPartType::class);

    // ── Réglages de la chorale ──────────────────────────────────────────
    // Heure habituelle des messes (KAN-106), proposée à la création d'une messe : lue par les trois rôles, réglée avec le droit
    // « régler les messes » (« Réglages des messes »). Seules les clés envoyées changent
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
    // Messes (KAN-21, US-16) : lecture pour les trois rôles, création et modification avec le droit « modifier les messes »
    // (KAN-114 ; avant, les trois rôles ; MassPolicy) ; suppression par le créateur de la messe, s'il a ce droit, ou l'admin,
    // contrôlée avec la messe par DeleteMassRequest. Chaque route contrôle le droit avec la classe : 403 avant tout 404.
    // Avant KAN-21, aucune route des messes ne contrôlait le rôle. `{mass}` est l'UUID de la messe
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
        // Animateurs (KAN-26) : droit « régler les messes » (KAN-114 ; avant, le bureau et l'admin) ; on choisit les membres
        // qui animent la messe (rôle de messe « Animation ») ; la réponse est la messe composée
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
        // Diapositives enregistrées (KAN-124) : générées à la première ouverture de leur écran, puis mises à jour d'après la
        // messe ; droit « modifier les messes », comme la composition (la lecture les enregistre). `{slide}` est l'UUID de la
        // diapositive ; chaque réponse est la liste des diapositives
        Route::get('/{mass}/slides', [MassSlideController::class, 'index'])
            ->can('update', Mass::class);
        Route::post('/{mass}/slides/reset', [MassSlideController::class, 'reset'])
            ->can('update', Mass::class);
        // Contenu d'une diapositive enregistré depuis l'éditeur (KAN-125)
        Route::put('/{mass}/slides/{slide}', [MassSlideController::class, 'update'])
            ->whereUuid('slide')
            ->can('update', Mass::class);
        Route::post('/{mass}/slides/{slide}/refresh', [MassSlideController::class, 'refresh'])
            ->whereUuid('slide')
            ->can('update', Mass::class);
        Route::post('/{mass}/slides/{slide}/keep', [MassSlideController::class, 'keep'])
            ->whereUuid('slide')
            ->can('update', Mass::class);
        Route::delete('/{mass}/slides/{slide}', [MassSlideController::class, 'destroy'])
            ->whereUuid('slide')
            ->can('update', Mass::class);
        // Diapositive ajoutée, déplacée ou remise de la corbeille (KAN-126) : posée derrière `after` (au début sans elle)
        Route::post('/{mass}/slides', [MassSlideController::class, 'store'])
            ->can('update', Mass::class);
        Route::post('/{mass}/slides/{slide}/move', [MassSlideController::class, 'move'])
            ->whereUuid('slide')
            ->can('update', Mass::class);
        Route::post('/{mass}/slides/{slide}/restore', [MassSlideController::class, 'restore'])
            ->whereUuid('slide')
            ->can('update', Mass::class);
        // Images des diapositives (KAN-127) : envoyées, puis citées par les objets image des diapositives ; lues avec le jeton
        // par l'éditeur, les miniatures et la projection. `{image}` est l'UUID de l'image
        Route::post('/{mass}/slide-images', [MassSlideImageController::class, 'store'])
            ->middleware('throttle:30,1,slide-images')
            ->can('update', Mass::class);
        Route::get('/{mass}/slide-images/{image}', [MassSlideImageController::class, 'show'])
            ->whereUuid('image')
            ->can('update', Mass::class);
    });

    // ── Membres & rôles ─────────────────────────────────────────────────
    Route::prefix('users')->group(function () {
        // Import Excel (KAN-31) : déclaré avant `/{user}` ; droit « gérer les membres » (KAN-114 ; avant, l'admin et le
        // bureau)
        Route::prefix('import')->middleware('can:import,'.User::class)->group(function () {
            Route::get('/template', [UserImportController::class, 'template']);
            Route::post('/preview', [UserImportController::class, 'preview']);
            Route::post('/', [UserImportController::class, 'import']);
            // Historique : l'admin voit tous les imports, les autres les leurs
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

    // ── Commissions et droits (KAN-114) ─────────────────────────────────
    // Écran « Commissions et droits », réservé à l'admin (porte `manage-rights`, RightsPolicy) : commissions (nom, membres,
    // droits) et droits du Bureau et du Membre. Les droits de l'admin ne se règlent pas : il les a tous. `{commission}` limité
    // à 18 chiffres, comme `{song}`
    Route::middleware('can:manage-rights')->group(function () {
        Route::prefix('commissions')->where(['commission' => '[0-9]{1,18}',])->group(function () {
            Route::get('/', [CommissionController::class, 'index']);
            Route::post('/', [CommissionController::class, 'store']);
            Route::put('/{commission}', [CommissionController::class, 'update']);
            Route::delete('/{commission}', [CommissionController::class, 'destroy']);
            // Membres et droits : la liste complète à chaque fois
            Route::put('/{commission}/members', [CommissionController::class, 'setMembers']);
            Route::put('/{commission}/rights', [CommissionController::class, 'setRights']);
        });

        Route::get('/roles', [RoleController::class, 'index']);
        // Bureau et Membre seulement : `admin`, ou un autre nom, donne un 404
        Route::put('/roles/{role}/rights', [RoleController::class, 'setRights'])
            ->whereIn('role', [RoleName::Bureau->value, RoleName::Member->value,]);
    });

    // ── Événements ──────────────────────────────────────────────────────
    // `{event}` est l'UUID de l'événement (KAN-117), traduit en identifiant avant le contrôleur (`Route::bind`,
    // AppServiceProvider) ; une adresse qui n'est pas un UUID donne un 404 de route. Lecture pour tout membre (KAN-118) ;
    // Policy appelée avec la classe : le refus 403 passe avant tout 404
    Route::prefix('events')->group(function () {
        // Liste (KAN-118) : `?period=upcoming|past&type=&page=`
        Route::get('/', [EventController::class, 'index'])->can('viewAny', Event::class);
        // Création (KAN-12, « Nouvel événement ») : droit « gérer les événements » (KAN-114)
        Route::post('/', [EventController::class, 'store'])->can('create', Event::class);
        // Choix de l'événement des présences (KAN-12) : à déclarer avant `/{event}`
        Route::get('/attendance-overview', [EventController::class, 'attendanceOverview'])
            ->can('manageAttendances', Event::class);
        // Fiche (KAN-118), modification, annulation et suppression (KAN-117)
        Route::get('/{event}', [EventController::class, 'show'])->whereUuid('event')->can('view', Event::class);
        Route::put('/{event}', [EventController::class, 'update'])->whereUuid('event')->can('update', Event::class);
        Route::put('/{event}/cancellation', [EventController::class, 'cancel'])
            ->whereUuid('event')
            ->can('update', Event::class);
        Route::delete('/{event}', [EventController::class, 'destroy'])->whereUuid('event')->can('delete', Event::class);
        // Inscriptions (KAN-119) : la sienne, pour tout membre (« S'inscrire », « Modifier mon inscription », « Annuler mon
        // inscription ») ; la liste nominative pour le responsable et le droit « gérer les événements », contrôlés par la
        // requête avec l'événement. Remplacent `POST /{event}/subscribe` et `POST /{event}/check-in`
        Route::put('/{event}/subscription', [EventSubscriptionController::class, 'save'])
            ->whereUuid('event')
            ->can('subscribe', Event::class);
        Route::put('/{event}/subscription/cancellation', [EventSubscriptionController::class, 'cancel'])
            ->whereUuid('event')
            ->can('subscribe', Event::class);
        Route::get('/{event}/subscriptions', [EventSubscriptionController::class, 'index'])
            ->whereUuid('event')
            ->can('viewAny', Event::class);
        // Saisie des présences (KAN-12, US-11) : droit « saisir les présences » (KAN-114)
        Route::get('/{event}/attendances', [EventController::class, 'attendances'])
            ->whereUuid('event')
            ->can('manageAttendances', Event::class);
        Route::put('/{event}/attendances', [EventController::class, 'recordAttendances'])
            ->whereUuid('event')
            ->can('manageAttendances', Event::class);
        // Cotisations (KAN-120) : droit « suivre les cotisations » (KAN-114). Le tableau, l'enregistrement d'un paiement et
        // son annulation (un paiement erroné est annulé, jamais effacé) ; chaque réponse est le tableau à jour. `{payment}`
        // est l'identifiant du paiement (18 chiffres au plus). Remplacent `/{event}/payments`, `/payments/users` et
        // `/payments/record`
        Route::get('/{event}/dues', [EventDuesController::class, 'index'])
            ->whereUuid('event')
            ->can('trackDues', Event::class);
        Route::post('/{event}/dues/payments', [EventDuesController::class, 'record'])
            ->whereUuid('event')
            ->can('trackDues', Event::class);
        Route::put('/{event}/dues/payments/{payment}/cancellation', [EventDuesController::class, 'cancel'])
            ->whereUuid('event')
            ->where('payment', '[0-9]{1,18}')
            ->can('trackDues', Event::class);
        // Historique des modifications (KAN-123) : inscriptions, paiements et présences, du plus récent au plus ancien, en
        // lecture seule (aucune route n'y écrit). Le responsable et le droit « gérer les événements », contrôlés par la
        // requête avec l'événement ; les lignes des paiements, en plus avec « suivre les cotisations »
        Route::get('/{event}/history', [EventHistoryController::class, 'index'])
            ->whereUuid('event')
            ->can('viewAny', Event::class);
    });

    // ── Types d'événements et lieux (KAN-117) ───────────────────────────
    // Lecture pour tout membre ; écriture avec le droit « gérer les événements » (« Réglages des événements »). Les types
    // s'enregistrent en une liste complète ; `{place}` limité à 18 chiffres, comme `{voiceType}`
    Route::get('/event-types', [EventTypeController::class, 'index'])->can('viewAny', Event::class);
    Route::put('/event-types', [EventTypeController::class, 'update'])->can('manageSettings', Event::class);
    Route::prefix('places')->where(['place' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [PlaceController::class, 'index'])->can('viewAny', Event::class);
        Route::post('/', [PlaceController::class, 'store'])->can('manageSettings', Event::class);
        Route::put('/{place}', [PlaceController::class, 'update'])->can('manageSettings', Event::class);
        Route::delete('/{place}', [PlaceController::class, 'destroy'])->can('manageSettings', Event::class);
    });

    // ── Historique de présence (KAN-22) ─────────────────────────────────
    // Celui du compte connecté seulement : aucun identifiant de membre dans l'adresse. `?page=`
    Route::get('/me/attendances', [AttendanceHistoryController::class, 'index']);

    // ── Cotisations du compte connecté (KAN-120) ───────────────────────
    // « Mes cotisations » du Profil : les événements où il doit une cotisation ou a payé. Pour tout membre (un des trois
    // rôles, comme la lecture des événements)
    Route::get('/me/dues', [MyDuesController::class, 'index'])->can('viewAny', Event::class);

    // ── Préférences (KAN-103) ───────────────────────────────────────────
    // Celles du compte connecté : informations de la liste du répertoire, thème, taille du texte des paroles
    Route::get('/me/preferences', [PreferencesController::class, 'show']);
    Route::patch('/me/preferences', [PreferencesController::class, 'update']);

    // ── Comptes liés (KAN-2) ────────────────────────────────────────────
    // Comptes Google et Facebook du compte connecté : liste, liaison (départ vers le fournisseur, puis retour avec le code
    // et le `state`, qui ne vaut que pour ce compte) et déliaison, refusée (409) si c'est le dernier moyen de connexion
    Route::prefix('me/social-accounts')->group(function () {
        Route::get('/', [SocialAccountController::class, 'index']);
        Route::post('/{provider}/redirect', [SocialAccountController::class, 'redirect'])
            ->whereIn('provider', SocialProvider::values())
            ->middleware('throttle:30,1,social-account-redirect');
        Route::post('/{provider}/callback', [SocialAccountController::class, 'callback'])
            ->whereIn('provider', SocialProvider::values())
            ->middleware('throttle:30,1,social-account-callback');
        Route::delete('/{provider}', [SocialAccountController::class, 'destroy'])
            ->whereIn('provider', SocialProvider::values());
    });

    // ── Classements (KAN-3, KAN-26) ─────────────────────────────────────
    // Lecture seule pour les trois rôles (porte `view-rankings`, RankingPolicy) : 403 pour un compte sans rôle
    Route::prefix('rankings')->middleware('can:view-rankings')->group(function () {
        // Top 7 de la présence (US-13), depuis le 1er janvier 2023
        Route::get('/attendance', [RankingController::class, 'attendance']);
        // Top 3 de l'animation (KAN-26, US-14) : messes animées depuis le 1er janvier 2023
        Route::get('/animation', [RankingController::class, 'animation']);
    });

    // ── Documentation ───────────────────────────────────────────────────
    // Lecture des documents publiés pour tout membre ; brouillons, écriture et catégories avec le droit « gérer la
    // documentation ». `{document}` est l'UUID du document. Chaque route contrôle le droit avec la classe : 403 avant tout 404
    Route::prefix('documents')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->can('viewAny', Document::class);
        Route::post('/', [DocumentController::class, 'store'])->can('manage', Document::class);
        Route::get('/{document}', [DocumentController::class, 'show'])
            ->whereUuid('document')
            ->can('viewAny', Document::class);
        // Mise en page coûteuse : 30 exports par minute et par compte
        Route::get('/{document}/pdf', [DocumentController::class, 'pdf'])
            ->whereUuid('document')
            ->can('viewAny', Document::class)
            ->middleware('throttle:30,1,document-pdf');
        Route::put('/{document}', [DocumentController::class, 'update'])
            ->whereUuid('document')
            ->can('manage', Document::class);
        Route::put('/{document}/content', [DocumentController::class, 'updateContent'])
            ->whereUuid('document')
            ->can('manage', Document::class);
        Route::post('/{document}/file', [DocumentController::class, 'replaceFile'])
            ->whereUuid('document')
            ->can('manage', Document::class);
        Route::put('/{document}/publication', [DocumentController::class, 'publish'])
            ->whereUuid('document')
            ->can('manage', Document::class);
        Route::delete('/{document}', [DocumentController::class, 'destroy'])
            ->whereUuid('document')
            ->can('manage', Document::class);
    });

    Route::prefix('document-categories')->where(['category' => '[0-9]{1,18}',])->group(function () {
        Route::get('/', [DocumentCategoryController::class, 'index'])->can('viewAny', Document::class);
        Route::post('/', [DocumentCategoryController::class, 'store'])->can('manage', Document::class);
        Route::put('/{category}', [DocumentCategoryController::class, 'update'])->can('manage', Document::class);
        Route::delete('/{category}', [DocumentCategoryController::class, 'destroy'])->can('manage', Document::class);
    });
});
