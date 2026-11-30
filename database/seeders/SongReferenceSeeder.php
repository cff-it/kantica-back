<?php

namespace Database\Seeders;

use App\Models\Song;
use App\Models\SongTheme;
use Illuminate\Database\Seeder;

/**
 * Cantiques de démonstration du répertoire (KAN-18) : les 13 cantiques de la maquette 03-Repertoire-et-voix/01-Repertoire,
 * avec leur auteur, leur référence et le thème liturgique de la maquette (KAN-23).
 *
 * Sert au développement et à la recette. Ces cantiques n'ont pas de section : les paroles se saisissent en modifiant le
 * cantique (KAN-13, un cantique modifié sans liste de sections garde les siennes). Se lance à la main
 * (`php artisan db:seed --class=SongReferenceSeeder`), jamais par `app:deploy`. Relancé, il ne crée que les titres absents
 * et ne pose le thème de la maquette que sur ses cantiques qui n'en ont aucun : aucun autre cantique, aucun thème déjà
 * choisi n'est modifié, rien n'est supprimé. Les thèmes de départ sont créés par la migration des thèmes ; un thème
 * renommé depuis par l'admin n'est plus trouvé et le cantique reste sans thème.
 */
class SongReferenceSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> titre, auteur, référence, thème */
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
        $themeIds = SongTheme::pluck('id', 'name');

        $created = 0;
        $themed = 0;

        foreach (self::SONGS as [$title, $author, $reference, $theme]) {
            $song = Song::firstOrCreate(['title' => $title,], ['author' => $author, 'reference' => $reference,]);
            $created += $song->wasRecentlyCreated ? 1 : 0;

            if (isset($themeIds[$theme]) && $song->themes()->doesntExist()) {
                $song->themes()->attach($themeIds[$theme]);
                $themed++;
            }
        }

        $this->command?->info(
            $created.' cantique(s) de démonstration créé(s), '.$themed.' thème(s) posé(s), '.Song::count().' au répertoire.',
        );
    }
}
