<?php

namespace App\Repositories;

use App\DTOs\Aelf\AelfReadingDTO;
use App\DTOs\Mass\MassSectionOrderItemDTO;
use App\Enums\MassElementKind;
use App\Enums\MassPeriod;
use App\Enums\MassRoleName;
use App\Enums\MassStatus;
use App\Exceptions\MassNotPublishedException;
use App\Models\Mass;
use App\Models\MassPart;
use App\Models\MassPartType;
use App\Models\MassRole;
use App\Models\MassRoleAssignment;
use App\Models\MassSong;
use App\Models\MassSongSection;
use App\Models\Song;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class MassRepository
{
    /**
     * Liste des messes (KAN-21) : « À venir » à partir de `$today` compris, de la plus proche à la plus lointaine ;
     * « Passées » de la plus récente à la plus ancienne. Chaque messe compte ses éléments qui acceptent un chant (KAN-107 : les
     * lectures et les annonces n'en ont jamais), et ceux qui en ont un (colonne « Chants » du web : « 5 / 17 chants »).
     * `$today` est la date du jour de la chorale (« 2026-11-30 »)
     */
    public function paginateForPeriod(MassPeriod $period, string $today, int $page, int $perPage): LengthAwarePaginator
    {
        $query = Mass::query()->withCount([
            'parts'                      => fn (Builder $parts) => $parts->where('allows_song', true),
            'parts as ready_parts_count' => fn (Builder $parts) => $parts->has('massSongs'),
        ]);

        // Comparaison directe, qui laisse un index sur `date` utilisable (revue de la PR). Sous SQLite, la date est rangée avec
        // une heure (« 2026-11-29 00:00:00 ») : la comparaison de textes avec « 2026-11-29 » donne le même résultat
        // Le même jour, par heure (KAN-106), les messes sans heure après les autres (même ordre sous PostgreSQL et SQLite, qui
        // ne rangent pas les valeurs nulles au même endroit), puis par création
        $withoutTime = $query->getQuery()->getGrammar()->wrap('time').' is null';

        if ($period === MassPeriod::Upcoming) {
            $query->where('date', '>=', $today)->orderBy('date')->orderByRaw($withoutTime)->orderBy('time')->orderBy('id');
        } else {
            $query->where('date', '<', $today)->orderByDesc('date')->orderByRaw($withoutTime)->orderByDesc('time')->orderByDesc('id');
        }

        return $query->paginate($perPage, ['*'], 'page', $page)->withQueryString();
    }

    public function findById(int $id): Mass
    {
        return Mass::findOrFail($id);
    }

    // Identifiant de la messe dont l'adresse porte cet UUID (KAN-105), `null` si aucune ne le porte. Les UUID sont rangés en
    // minuscules : une adresse en majuscules désigne la même messe. Une valeur qui n'est pas un UUID donne `null` sans
    // requête : comparée à la colonne `uuid` de PostgreSQL, elle finirait en erreur 500 (revue de la PR : une route future
    // qui nommerait `{mass}` sans la contrainte de forme du groupe)
    public function idForUuid(string $uuid): ?int
    {
        if (!Str::isUuid($uuid)) {
            return null;
        }

        $id = Mass::query()->where('uuid', Str::lower($uuid))->value('id');

        return $id === null ? null : (int) $id;
    }

    // Messe verrouillée jusqu'à la fin de la transaction (duplication, KAN-24) : sa suppression attend la fin de la copie
    public function findByIdForUpdate(int $id): Mass
    {
        return Mass::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Parties d'une messe à recopier (KAN-24), dans l'ordre, verrouillées jusqu'à la fin de la transaction (une composition
     * verrouille la partie qu'elle modifie : elle passe avant ou après la copie), avec leur cantique et son ordre de chant.
     *
     * Les cantiques de ces parties sont ensuite verrouillés en lecture (revue de la PR) : leur suppression par l'admin (qui
     * emporte, par cascade, les cantiques de la source) attend la fin de la copie, au lieu de faire échouer l'insertion de la
     * copie sur une clé étrangère (erreur 500). Cantiques et ordres de chant sont relus après ce verrou : un cantique supprimé
     * juste avant n'est plus là, sa partie est copiée vide. Les sections de l'ordre, elles, ne peuvent pas être supprimées
     * tant que la source les utilise (règle de KAN-38).
     *
     * @return Collection<int, MassPart>
     */
    public function findPartsForCopy(int $massId): Collection
    {
        $parts = MassPart::query()
            ->where('mass_id', $massId)
            ->orderBy('position')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        Song::query()
            ->whereIn('id', MassSong::query()->whereIn('mass_part_id', $parts->pluck('id'))->select('song_id'))
            ->orderBy('id')
            ->sharedLock()
            ->get(['id',]);

        return $parts->load('massSong.sections');
    }

    // Copie d'un élément dans une autre messe (KAN-24) : même place, même libellé, même type, même catégorie, même texte
    // (KAN-107) ; son chant et son ordre de chant, cases comprises, avec de nouveaux identifiants. Un élément qui reçoit une
    // lecture du jour (KAN-109) garde laquelle, mais pas son contenu : la copie a une autre date, ses lectures seront les siennes
    public function copyPart(MassPart $source, Mass $target): void
    {
        $isReading = $source->reading !== null;
        $part = $target->parts()->create([
            'mass_part_type_id' => $source->mass_part_type_id,
            'position'          => $source->position,
            'label'             => $source->label,
            'kind'              => $source->kind,
            'song_category_id'  => $source->song_category_id,
            'allows_song'       => $source->allows_song,
            'allows_text'       => $source->allows_text,
            'text'              => $isReading ? null : $source->text,
            'reading'           => $source->reading,
            'projected'         => $source->projected,
        ]);

        if ($source->massSong === null) {
            return;
        }

        $massSong = $part->massSongs()->create([
            'song_id'        => $source->massSong->song_id,
            'specific_title' => $source->massSong->specific_title,
        ]);

        $this->insertSectionOrder($massSong, $source->massSong->sections->map(
            fn (MassSongSection $item) => new MassSectionOrderItemDTO(sectionId: $item->song_section_id, selected: $item->selected),
        )->all());
    }

    // Nouvelle messe (KAN-21) : avec ses parties dans l'ordre et leur type
    public function findWithParts(int $id): Mass
    {
        return Mass::with(['parts',])->findOrFail($id);
    }

    // Messe composée (KAN-7, KAN-17) : parties dans l'ordre, cantique de chaque partie avec ses sections et ses thèmes, et
    // ordre de chant ; animateurs avec leurs prénoms (KAN-26). Nombre de requêtes constant, quel que soit le nombre de
    // parties et d'animateurs
    public function findWithComposition(int $id): Mass
    {
        return Mass::with([
            'parts.massSong.song.sections',
            'parts.massSong.song.categories',
            'parts.massSong.sections',
            'animationAssignments.user.firstnames',
        ])->findOrFail($id);
    }

    // Rôle de messe « Animation » (KAN-26), créé par sa migration ; recréé s'il a disparu, pour que la saisie ne dépende
    // pas d'une ligne de référence. Le nom est unique en base : deux recréations simultanées n'en font qu'une
    // (`firstOrCreate` relit la ligne quand l'insertion heurte l'index)
    public function animationRole(): MassRole
    {
        return MassRole::query()->firstOrCreate(['name' => MassRoleName::Animation->value,]);
    }

    /**
     * Identifiants des animateurs d'une messe (KAN-26).
     *
     * @return list<int>
     */
    public function animatorIds(Mass $mass, MassRole $role): array
    {
        return MassRoleAssignment::query()
            ->where('mass_id', $mass->id)
            ->where('mass_role_id', $role->id)
            ->pluck('user_id')
            ->all();
    }

    /**
     * @param  list<int>  $userIds
     */
    public function addAnimators(Mass $mass, MassRole $role, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        $now = now();

        // insertOrIgnore : un animateur déjà affecté (index unique) donne le résultat voulu, sans faire échouer la saisie
        MassRoleAssignment::insertOrIgnore(array_map(fn (int $userId) => [
            'mass_id'      => $mass->id,
            'mass_role_id' => $role->id,
            'user_id'      => $userId,
            'created_at'   => $now,
            'updated_at'   => $now,
        ], $userIds));
    }

    /**
     * @param  list<int>  $userIds
     */
    public function removeAnimators(Mass $mass, MassRole $role, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        MassRoleAssignment::query()
            ->where('mass_id', $mass->id)
            ->where('mass_role_id', $role->id)
            ->whereIn('user_id', $userIds)
            ->delete();
    }

    // Statut du programme (KAN-110). Depuis KAN-105, le lien d'un programme est l'adresse de la messe (son UUID) : le statut
    // ne crée plus de jeton de partage
    public function setStatus(Mass $mass, MassStatus $status): void
    {
        $mass->forceFill(['status' => $status,])->save();
    }

    // Messe lue sans connexion par l'UUID de son adresse (KAN-105), avec ses parties, leur chant et son ordre de chant
    // (programme et paroles publiques). 404 si aucune ne le porte ; un brouillon (KAN-110) lève MassNotPublishedException
    // (404 avec son code, rien de la messe). Le contrôle n'existe qu'ici, pour toutes les lectures publiques (revue de la PR)
    public function findPublishedByUuid(string $uuid): Mass
    {
        $mass = Mass::query()->where('uuid', Str::lower($uuid))->firstOrFail();

        // Statut rangé : « prêt » couvre aussi un programme terminé (prêt, date passée), toujours lisible. La composition n'est
        // chargée qu'ensuite : rien n'est lu d'un brouillon (revue de la PR)
        if ($mass->status !== MassStatus::Ready) {
            throw new MassNotPublishedException();
        }

        return $mass->load([
            'parts.massSong.song.sections',
            'parts.massSong.sections',
        ]);
    }

    // Messe d'un ancien lien de partage (KAN-11, `/public/masses/{jeton}`), réduite à son UUID : le lien mène à la nouvelle
    // adresse (KAN-105). Seulement pour un programme prêt ou terminé, comme avant (KAN-110) : 404 pour un brouillon, sans
    // donner son UUID (revue de la PR), et pour un jeton inconnu
    public function findPublishedByShareToken(string $token): Mass
    {
        return Mass::query()
            ->select(['id', 'uuid',])
            ->where('share_token', $token)
            ->where('status', MassStatus::Ready)
            ->firstOrFail();
    }

    // Programme d'une messe (KAN-5, KAN-19) : comme la composition, sans les thèmes des cantiques. Nombre de requêtes
    // constant, quel que soit le nombre de parties
    public function findForProgram(int $id): Mass
    {
        return Mass::with([
            'parts.massSong.song.sections',
            'parts.massSong.sections',
        ])->findOrFail($id);
    }

    // Partie d'une messe, verrouillée jusqu'à la fin de la transaction : deux compositions de la même partie passent l'une
    // après l'autre. Une partie d'une autre messe donne un 404
    /**
     * Élément ajouté en dernier à une messe (KAN-107), copie de ce qu'on lui donne.
     *
     * @param  array{label: string, kind: MassElementKind, song_category_id: int|null, allows_song: bool, allows_text: bool}  $attributes
     */
    public function addPart(Mass $mass, array $attributes): MassPart
    {
        return $mass->parts()->create([
            ...$attributes,
            'position' => (int) MassPart::query()->where('mass_id', $mass->id)->max('position') + 1,
        ]);
    }

    public function countParts(int $massId): int
    {
        return MassPart::query()->where('mass_id', $massId)->count();
    }

    /**
     * Identifiants des éléments d'une messe, dans leur ordre.
     *
     * @return list<int>
     */
    public function partIds(int $massId): array
    {
        return MassPart::query()
            ->where('mass_id', $massId)
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Places des éléments d'une messe (KAN-107) : 1, 2, 3… dans l'ordre donné.
     *
     * @param  list<int>  $partIds
     */
    public function setPartPositions(int $massId, array $partIds): void
    {
        foreach ($partIds as $index => $partId) {
            MassPart::query()->where('mass_id', $massId)->whereKey($partId)->update(['position' => $index + 1,]);
        }
    }

    // Libellé et texte d'un élément (KAN-107)
    public function updatePart(MassPart $part, array $attributes): void
    {
        $part->forceFill($attributes)->save();
    }

    // L'élément part avec son chant et son ordre de chant (cascades de la base)
    public function deletePart(MassPart $part): void
    {
        $part->delete();
    }

    public function findPartOfMassForUpdate(int $massId, int $partId): MassPart
    {
        return MassPart::query()
            ->where('mass_id', $massId)
            ->lockForUpdate()
            ->findOrFail($partId);
    }

    // Cantique d'une partie (la ligne de `mass_songs` seule), ou null pour une partie vide
    public function findPartSong(MassPart $part): ?MassSong
    {
        return $part->massSong()->first();
    }

    /**
     * Le cantique de la partie est remplacé (KAN-7) : l'ancien part avec son ordre de chant (cascade de la base), le nouveau
     * reçoit l'ordre par défaut, celui du répertoire (décision du cadrage : chaque section une fois, toutes cochées).
     */
    public function replacePartSong(MassPart $part, Song $song): void
    {
        $part->massSongs()->delete();

        $massSong = $part->massSongs()->create(['song_id' => $song->id,]);

        $this->insertSectionOrder($massSong, $song->sections->map(
            fn ($section) => new MassSectionOrderItemDTO(sectionId: $section->id, selected: true),
        )->all());
    }

    // Le cantique de la partie est retiré (KAN-7), avec son ordre de chant (cascade de la base)
    public function removePartSong(MassPart $part): void
    {
        $part->massSongs()->delete();
    }

    /**
     * Ordre de chant remplacé en entier (KAN-17) : la position est le rang dans la liste.
     *
     * @param  list<MassSectionOrderItemDTO>  $items
     */
    public function replaceSectionOrder(MassSong $massSong, array $items): void
    {
        $massSong->sections()->delete();

        $this->insertSectionOrder($massSong, $items);
    }

    /**
     * @param  list<MassSectionOrderItemDTO>  $items
     */
    private function insertSectionOrder(MassSong $massSong, array $items): void
    {
        $now = now();

        MassSongSection::query()->insert(array_map(
            fn (MassSectionOrderItemDTO $item, int $position) => [
                'mass_song_id'    => $massSong->id,
                'song_section_id' => $item->sectionId,
                'position'        => $position,
                'selected'        => $item->selected,
                'created_at'      => $now,
                'updated_at'      => $now,
            ],
            $items,
            array_keys($items),
        ));
    }

    public function create(array $data): Mass
    {
        return Mass::create($data);
    }

    // Éléments d'une nouvelle messe (KAN-107) : la copie de la structure de la chorale, dans son ordre. Chaque élément garde
    // le libellé, le type, la catégorie et ce qu'accepte l'élément de la structure au moment de la création. Les éléments
    // « Dimanche seulement » ne sont copiés que pour une messe dominicale (KAN-106)
    public function createParts(Mass $mass, bool $isSundayMass): void
    {
        MassPartType::query()
            ->when(!$isSundayMass, fn (Builder $elements) => $elements->where('sunday_only', false))
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(fn (MassPartType $element, int $index) => $mass->parts()->create([
                'mass_part_type_id' => $element->id,
                'position'          => $index + 1,
                'label'             => $element->name,
                'kind'              => $element->kind,
                'song_category_id'  => $element->song_category_id,
                'allows_song'       => $element->allows_song,
                'allows_text'       => $element->allows_text,
                'reading'           => $element->reading,
            ]));
    }

    public function update(Mass $mass, array $data): void
    {
        $mass->update($data);
    }

    // La messe a-t-elle un élément qui reçoit une lecture du jour (KAN-109) ?
    public function hasReadingParts(int $massId): bool
    {
        return MassPart::query()->where('mass_id', $massId)->whereNotNull('reading')->exists();
    }

    /**
     * Éléments d'une messe qui reçoivent une lecture du jour (KAN-109), verrouillés jusqu'à la fin de la transaction : une
     * modification de l'élément (texte, libellé) passe avant ou après leur remplissage.
     *
     * @return Collection<int, MassPart>
     */
    public function readingPartsForUpdate(int $massId): Collection
    {
        return MassPart::query()->where('mass_id', $massId)->whereNotNull('reading')->orderBy('id')->lockForUpdate()->get();
    }

    // Lecture du jour d'un élément (KAN-109) : sa référence, son titre et son texte, remplacés ; sans lecture ce jour-là, vidés.
    // Un élément qui reçoit un texte l'accepte désormais (une acclamation dont on aurait décoché le texte)
    public function setReading(MassPart $part, ?AelfReadingDTO $reading): void
    {
        $part->forceFill([
            'reference'   => $reading?->reference,
            'title'       => $reading?->title,
            'text'        => $reading?->text,
            'allows_text' => $part->allows_text || $reading?->text !== null,
        ])->save();
    }

    // Les parties, leurs cantiques, les ordres de sections et les rôles de la messe partent avec elle (cascades de la base)
    public function delete(Mass $mass): void
    {
        $mass->delete();
    }

    public function findPartById(int $partId): MassPart
    {
        return MassPart::findOrFail($partId);
    }
}
