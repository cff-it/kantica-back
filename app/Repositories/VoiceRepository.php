<?php

namespace App\Repositories;

use App\Models\UserProfile;
use App\Models\Voice;
use App\Models\VoiceGroup;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Pupitres (`voice_groups` : S, A, T, B) et types de voix de chaque pupitre (`voices`, KAN-116 : baryton, basse chantante…,
 * anciennes voix précises S1, S2…). Un type de voix appartient à un seul pupitre ; son nom n'y existe qu'une fois.
 */
class VoiceRepository
{
    // Index unique du nom d'un type dans son pupitre, posé par la migration 2026_12_04_000004
    public const string TYPE_NAME_UNIQUE_INDEX = 'voices_group_name_unique';

    // Pupitres dans l'ordre de création (S, A, T, B), y compris ceux sans aucun membre
    public function allGroups(): Collection
    {
        return VoiceGroup::orderBy('id')->get();
    }

    /**
     * Pupitres (S, A, T, B) avec leurs types de voix, dans l'ordre de création (celui des listes de départ, puis les types
     * ajoutés par l'admin), et le nombre de fiches qui portent chaque type : deux requêtes.
     *
     * @return Collection<int, VoiceGroup>
     */
    public function groupsWithTypes(): Collection
    {
        return VoiceGroup::query()
            ->with(['voices' => fn ($types) => $types->withCount('profiles')->orderBy('id'),])
            ->orderBy('id')
            ->get();
    }

    // Le groupe est identifié par son abréviation ; le nom est mis à jour s'il a changé
    public function updateOrCreateGroup(string $abbreviation, string $name): VoiceGroup
    {
        return VoiceGroup::updateOrCreate(
            ['abbreviation' => $abbreviation,],
            ['name' => $name,],
        );
    }

    public function findGroupByAbbreviation(string $abbreviation): VoiceGroup
    {
        return VoiceGroup::where('abbreviation', $abbreviation)->firstOrFail();
    }

    /**
     * @return array<string, int> identifiant de chaque pupitre, indexé par son abréviation (S, A, T, B)
     */
    public function groupIdsByAbbreviation(): array
    {
        return VoiceGroup::pluck('id', 'abbreviation')->all();
    }

    public function findType(int $id): Voice
    {
        return Voice::findOrFail($id);
    }

    // À appeler dans une transaction : deux changements d'un même type (renommage, suppression) passent l'un après l'autre,
    // et une fiche qui reçoit ce type (verrou partagé, findTypeInGroupForShare) passe avant ou après sa suppression
    public function findTypeForUpdate(int $id): Voice
    {
        return Voice::lockForUpdate()->findOrFail($id);
    }

    // Le type de ce nom dans le pupitre, ou null (nom exact, celui que renvoient la fiche et la liste des types)
    public function findTypeInGroup(int $groupId, string $name): ?Voice
    {
        return Voice::where('vocal_group_id', $groupId)->where('name', $name)->first();
    }

    // Même lecture, verrouillée en partage jusqu'à la fin de la transaction : le type ne peut plus être supprimé ni renommé
    // avant que la fiche qui le reçoit soit écrite. Null s'il vient d'être supprimé ou renommé
    public function findTypeInGroupForShare(int $groupId, string $name): ?Voice
    {
        return Voice::where('vocal_group_id', $groupId)->where('name', $name)->sharedLock()->first();
    }

    // Le type gardé par une fiche existe-t-il encore ? Verrouillé en partage, comme ci-dessus
    public function typeStillExistsForShare(int $id): bool
    {
        return Voice::whereKey($id)->sharedLock()->exists();
    }

    public function createType(VoiceGroup $group, string $name): Voice
    {
        return Voice::create([
            'vocal_group_id' => $group->id,
            'name'           => $name,
        ]);
    }

    public function renameType(Voice $type, string $name): Voice
    {
        $type->update(['name' => $name,]);

        return $type;
    }

    // Les fiches qui portaient ce type le perdent ; leur pupitre reste. Écrit à part, sans compter sur la clé étrangère
    // (`nullOnDelete`) : le nombre de fiches touchées ne dépend pas de la base
    public function deleteType(Voice $type): void
    {
        UserProfile::where('voice_id', $type->id)->update(['voice_id' => null,]);
        $type->delete();
    }

    // Avec le nombre de fiches qui le portent (réponse de l'ajout et du renommage)
    public function withMembersCount(Voice $type): Voice
    {
        return $type->loadCount('profiles');
    }

    // Le nom est-il déjà pris dans ce pupitre, sans tenir compte de la casse ni des accents (« Léger », « leger ») ? Comparaison
    // en PHP, comme les commissions : LOWER() de SQLite ignore les lettres accentuées. Un pupitre a quelques types
    public function isTypeNameTaken(int $groupId, string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return Voice::query()
            ->where('vocal_group_id', $groupId)
            ->when($exceptId !== null, fn ($types) => $types->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation d'unicité vient-elle de l'index du nom ? Son nom sous PostgreSQL, ses colonnes sous SQLite
    public function isTypeNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::TYPE_NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'voices.vocal_group_id, voices.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
}
