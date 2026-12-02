<?php

namespace Database\Seeders;

use App\Actions\Song\RefreshSongSearchAction;
use App\Models\Song;
use App\Models\SongCategory;
use Illuminate\Database\Seeder;

/**
 * Cantiques de démonstration du répertoire (KAN-18) : les 13 cantiques de la maquette 03-Repertoire-et-voix/01-Repertoire,
 * avec leur auteur, leur cote et la catégorie de la maquette (thème liturgique de KAN-23, catégorie depuis KAN-95).
 *
 * Sert au développement et à la recette. Ces cantiques n'ont pas de section : les paroles se saisissent en modifiant le
 * cantique (KAN-13, un cantique modifié sans liste de sections garde les siennes). Se lance à la main
 * (`php artisan db:seed --class=SongReferenceSeeder`), jamais par `app:deploy`. Relancé, il ne crée que les titres absents
 * et ne pose la catégorie de la maquette que sur ses chants qui n'en ont aucune : aucun autre chant, aucune catégorie déjà
 * choisie n'est modifiée, rien n'est supprimé. Les catégories (temps liturgiques, thèmes Marial et Pentecôte) viennent des
 * migrations ; une catégorie renommée depuis par l'admin n'est plus trouvée et le chant reste sans catégorie.
 */
class SongReferenceSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> titre, auteur, cote, catégorie */
    private const array SONGS = [
        ['Adeste fideles', 'John Francis Wade', '012', 'Noël',],
        ['Alma Redemptoris Mater', 'Grégorien', '003', 'Avent',],
        ['Ave Maria', 'Grégorien', '005', 'Marial',],
        ['Il est né le divin Enfant', 'Traditionnel', '041', 'Noël',],
        ['Kyrie XVII', 'Grégorien', '060', 'Avent',],
        ['Les anges dans nos campagnes', 'Traditionnel', '044', 'Noël',],
        ['Minuit, chrétiens', 'Adolphe Adam', '058', 'Noël',],
        ['Ô filii et filiae', 'Jean Tisserand', '071', 'Pâques',],
        ['Rorate caeli', 'Grégorien', '083', 'Avent',],
        ['Salve Regina', 'Grégorien', '090', 'Marial',],
        ['Veni Creator Spiritus', 'Raban Maur', '097', 'Pentecôte',],
        ['Venez, divin Messie', 'Abbé Pellegrin', '099', 'Avent',],
        ['Victimae paschali laudes', 'Wipo de Bourgogne', '101', 'Pâques',],
    ];

    public function run(): void
    {
        $categoryIds = SongCategory::pluck('id', 'name');

        $created = 0;
        $categorized = 0;

        foreach (self::SONGS as [$title, $author, $reference, $category]) {
            $song = Song::firstOrCreate(['title' => $title,], ['author' => $author, 'reference' => $reference,]);
            $created += $song->wasRecentlyCreated ? 1 : 0;

            if (isset($categoryIds[$category]) && $song->categories()->doesntExist()) {
                $song->categories()->attach($categoryIds[$category]);
                $categorized++;
            }
        }

        // Texte de recherche (KAN-101) : les catégories viennent d'être posées hors des actions
        app(RefreshSongSearchAction::class)(all: true);

        $this->command?->info(
            $created.' chant(s) de démonstration créé(s), '.$categorized.' catégorie(s) posée(s), '.Song::count().' au répertoire.',
        );
    }
}
