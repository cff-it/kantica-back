<?php

namespace App\Providers;

use App\Models\UserProfile;
use App\Policies\MemberProfilePolicy;
use App\Policies\RankingPolicy;
use App\Policies\RightsPolicy;
use App\Repositories\DocumentRepository;
use App\Repositories\EventRepository;
use App\Repositories\MassRepository;
use App\Repositories\UserRepository;
use App\Services\UserRightsService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Droits des comptes (KAN-114) : une instance par requête (et par tâche de la file), qui garde les droits déjà lus
        $this->app->scoped(UserRightsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // KAN-28 : 8 caractères minimum, majuscule, minuscule, chiffre et caractère spécial
        Password::defaults(fn () => Password::min(8)->mixedCase()->numbers()->symbols());

        // KAN-33 : fiches de recensement des autres membres (nom de policy non devinable depuis le modèle)
        Gate::policy(UserProfile::class, MemberProfilePolicy::class);

        // KAN-3 : classements, sans modèle propre (routes `/api/rankings`)
        Gate::define('view-rankings', [RankingPolicy::class, 'view']);

        // KAN-114 : écran « Commissions et droits », sans modèle propre (routes `/api/commissions` et `/api/roles`)
        Gate::define('manage-rights', [RightsPolicy::class, 'manage']);

        // KAN-105 : les adresses des messes portent leur UUID (`/api/masses/{mass}`). Il est traduit en identifiant avant le
        // contrôleur, qui, avec les requêtes et les actions, travaille toujours sur l'identifiant. La traduction ne lève
        // jamais d'erreur : une messe inconnue donne 0, que les actions refusent ensuite (404). Le rôle, contrôlé par la
        // route après cette traduction, garde donc son 403 avant tout 404
        Route::bind('mass', fn (string $value) => app(MassRepository::class)->idForUuid($value) ?? 0);

        // KAN-117 : même traduction pour les événements (`/api/events/{event}` et ses sous-routes)
        Route::bind('event', fn (string $value) => app(EventRepository::class)->idForUuid($value) ?? 0);

        // Documentation : même traduction (`/api/documents/{document}`)
        Route::bind('document', fn (string $value) => app(DocumentRepository::class)->idForUuid($value) ?? 0);

        // KAN-113 : même traduction pour les comptes (`/api/members/{member}`, `/api/users/{user}`, lien de vérification de
        // l'adresse). Un contrôleur qui attend un `User` le reçoit ensuite par la liaison implicite, sur cet identifiant
        Route::bind('member', fn (string $value) => app(UserRepository::class)->idForUuid($value) ?? 0);
        Route::bind('user', fn (string $value) => app(UserRepository::class)->idForUuid($value) ?? 0);

        // Hors production, tous les mails (Mailable et Notification) sont redirigés vers une seule boîte de test.
        // Sans effet si MAIL_ALWAYS_TO est vide.
        $alwaysTo = config('mail.always_to');

        if (filled($alwaysTo) && !$this->app->isProduction()) {
            Mail::alwaysTo($alwaysTo);
        }
    }
}
