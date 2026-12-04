<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Song;
use App\Models\User;
use App\Services\UserRightsService;

// Aucun droit du répertoire ne dépend encore du cantique, d'où `?Song $song = null` : les routes appellent la Policy avec
// la classe (403 avant tout 404), les FormRequests de KAN-38 et la fiche (KAN-25, `can.update` de SongDetailResource)
// avec le cantique. SongPolicyTest vérifie que les deux appels donnent la même réponse
class SongPolicy
{
    public function __construct(private readonly UserRightsService $rights) {}

    // Répertoire (US-04) : tous les rôles, de Membre à Admin. Le compte doit aussi être validé (middleware de la route)
    public function viewAny(User $user): bool
    {
        return $user->hasRole([RoleName::Admin->value, RoleName::Bureau->value, RoleName::Member->value,]);
    }

    // Un cantique se lit avec le même droit que la liste (la route `GET /songs/{song}` applique `viewAny`)
    public function view(User $user, ?Song $song = null): bool
    {
        return $this->viewAny($user);
    }

    // Ajout, modification et suppression : droit « gérer le répertoire » (KAN-114 ; avant, l'admin seul, KAN-13)
    public function create(User $user): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function update(User $user, ?Song $song = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    public function delete(User $user, ?Song $song = null): bool
    {
        return $this->rights->has($user, PermissionName::ManageSongs);
    }

    // Partitions (KAN-100) : dépôt, masquage, retrait, et lecture des partitions masquées : droit « déposer des partitions »
    // (KAN-114 ; avant, l'admin seul). Les routes l'appellent avec la classe, les FormRequests avec le cantique
    public function manageScores(User $user, ?Song $song = null): bool
    {
        return $this->rights->has($user, PermissionName::UploadScores);
    }
}
