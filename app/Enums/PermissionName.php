<?php

namespace App\Enums;

/**
 * Les neuf droits (KAN-114, décisions du cadrage du lot 7 ; `manage_documents` depuis le menu « Documentation ») : une permission Spatie chacun (garde `web`). Un compte a ceux de
 * son rôle et ceux de ses commissions ; l'admin les a tous, toujours (UserRightsService). L'ordre des cas est celui de `rights`
 * dans `GET /api/me` et des listes de droits des réponses.
 */
enum PermissionName: string
{
    // Chants (fiche, strophes, liens, noms usuels), catégories, livrets, messes chantées
    case ManageSongs = 'manage_songs';
    // Partitions d'un chant : dépôt, masquage, retrait ; les partitions masquées ne sont montrées qu'à ce droit
    case UploadScores = 'upload_scores';
    // Créer, modifier, dupliquer une messe, son programme, ses lectures et son statut ; supprimer celles qu'on a créées
    case EditMasses = 'edit_masses';
    // Régler les messes : structure, heure habituelle, animateurs d'une messe
    case ConfigureMasses = 'configure_masses';
    // Liste et fiches des membres, ajout, voix, validation d'un compte, export, import
    case ManageMembers = 'manage_members';
    // Créer un événement ; inscriptions à un événement (jusqu'au lot 8)
    case ManageEvents = 'manage_events';
    // Saisie des présences et pointage
    case RecordAttendances = 'record_attendances';
    // Cotisations d'un événement
    case TrackDues = 'track_dues';
    // Documentation : documents (brouillons compris), PDF importés et catégories
    case ManageDocuments = 'manage_documents';

    /**
     * Rôles qui reçoivent le droit à sa création (SyncPermissionsAction), une seule fois : ces droits de départ reproduisent
     * le fonctionnement d'avant KAN-114 (Membre : modifier les messes ; Bureau : tout sauf le répertoire et les partitions).
     * L'admin n'y figure pas : il a tous les droits sans permission enregistrée.
     *
     * @return list<RoleName>
     */
    public function startingRoles(): array
    {
        return match ($this) {
            // `ManageDocuments` : à une commission, que l'admin choisit
            self::ManageSongs, self::UploadScores, self::ManageDocuments => [],
            self::EditMasses => [RoleName::Bureau, RoleName::Member,],
            self::ConfigureMasses,
            self::ManageMembers,
            self::ManageEvents,
            self::RecordAttendances,
            self::TrackDues => [RoleName::Bureau,],
        };
    }

    /**
     * Noms des droits donnés, sans doublon, rangés dans l'ordre des cas ; un nom inconnu est ignoré.
     *
     * @param  iterable<string>  $names
     * @return list<string>
     */
    public static function inOrder(iterable $names): array
    {
        $given = collect($names)->all();

        return array_values(array_map(
            fn (self $right) => $right->value,
            array_filter(self::cases(), fn (self $right) => in_array($right->value, $given, true)),
        ));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $right) => $right->value, self::cases());
    }
}
