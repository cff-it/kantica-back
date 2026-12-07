<?php

namespace Tests\Feature\Mass;

use App\Actions\Mass\DeleteMassAction;
use App\Enums\RoleName;
use App\Models\Mass;
use App\Models\MassSlide;
use App\Models\MassSlideImage;
use App\Models\User;
use Closure;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

// Images et formes des diapositives (KAN-127) : envoi d'une image (PNG ou JPEG de 10 Mo au plus, 100 par messe), lecture avec
// le jeton, objets image et forme enregistrés et contrôlés, nettoyage des images qu'aucune diapositive ne cite plus, fichiers
// retirés avec la messe. Le PPTX : GenerateMassPptxTest ; les droits de chaque route : MassSlidesTest et MassAddressTest
class MassSlideImagesTest extends TestCase
{
    use ComposesMasses;
    use MakesSlideImages;
    use RefreshDatabase;

    private const string UNKNOWN_UUID = '0193a5b2-7c1d-7e4f-8a9b-0c1d2e3f4a5b';

    private const string UNAVAILABLE = 'Cette image n\'est plus disponible : retirez-la de la diapositive.';

    private const string FULL = 'Une messe ne peut pas avoir plus de 100 images. Les images qu\'aucune diapositive n\'utilise '
        .'sont retirées un jour après leur envoi, à la prochaine ouverture des diapositives.';

    // GIF d'un pixel : une image, mais ni un PNG ni un JPEG
    private const string GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    private User $member;

    private Mass $mass;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('kantica.slide_images.disk'));
        $this->seed(RoleSeeder::class);
        $this->member = $this->userWithRole(RoleName::Member);
        $this->mass = $this->createMass($this->member);
        Sanctum::actingAs($this->member);
    }

    // Un PNG envoyé : rangé sous l'UUID de la messe, décrit par sa taille et son poids, relu tel quel avec le jeton
    public function test_a_png_is_stored_and_read_back(): void
    {
        $png = self::png(40, 20);

        $data = $this->upload('fond.png', $png)->assertCreated()->json('data');

        $image = MassSlideImage::query()->sole();
        $this->assertSame(['uuid' => $image->uuid, 'mime' => 'image/png', 'width' => 40, 'height' => 20, 'size' => strlen($png),], $data);
        $this->assertSame([$this->mass->id, 1,], [$image->mass_id, $image->orientation,]);
        $this->assertMatchesRegularExpression('#^slide-images/'.$this->mass->uuid.'/[A-Za-z0-9]{40}\.png$#', $image->path);
        $this->assertSame($png, $this->disk()->get($image->path));

        $response = $this->get($this->imageUrl($image->uuid))->assertOk();

        $this->assertSame($png, $response->streamedContent());
        $response->assertHeader('Content-Type', 'image/png');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline; filename=image-'.$image->uuid.'.png', $response->headers->get('Content-Disposition'));

        foreach (['private', 'max-age=31536000', 'immutable',] as $directive) {
            $this->assertStringContainsString($directive, $response->headers->get('Cache-Control'));
        }

        // UUID en majuscules : la même image
        $this->get($this->imageUrl(strtoupper($image->uuid)))->assertOk();
    }

    // Un JPEG tourné d'un quart de tour par son EXIF (orientation 6) : largeur et hauteur échangées, comme le navigateur l'affiche ;
    // le fichier est gardé tel quel (l'orientation n'est remise à 1 que dans le PPTX)
    public function test_a_turned_jpeg_gets_its_displayed_size(): void
    {
        $jpeg = self::withOrientation(base64_decode(self::JPEG), 6);

        $data = $this->upload('photo.jpg', $jpeg)->assertCreated()->json('data');

        $this->assertSame(['image/jpeg', 2, 4, strlen($jpeg),], [$data['mime'], $data['width'], $data['height'], $data['size'],]);
        $image = MassSlideImage::query()->sole();
        $this->assertSame(6, $image->orientation);
        $this->assertStringEndsWith('.jpg', $image->path);
        $this->assertSame($jpeg, $this->disk()->get($image->path));
    }

    // Un JPEG sans orientation (ou tourné d'un demi-tour) garde la taille de son fichier
    public function test_a_jpeg_without_quarter_turn_keeps_its_size(): void
    {
        $this->upload('photo.jpeg', base64_decode(self::JPEG))->assertCreated()->assertJsonPath('data.width', 4)->assertJsonPath('data.height', 2);
        $this->upload('photo.jpeg', self::withOrientation(base64_decode(self::JPEG), 3))->assertCreated()->assertJsonPath('data.width', 4);

        $this->assertSame([1, 3,], MassSlideImage::query()->orderBy('id')->pluck('orientation')->all());
    }

    // Un fichier qui n'est pas un PNG ou un JPEG lisible, de 10 Mo et 8000 pixels de côté au plus : refusé, un seul message,
    // rien n'est rangé
    #[DataProvider('invalidFiles')]
    public function test_a_file_that_is_not_an_allowed_image_is_refused(Closure $body, string $message): void
    {
        $response = $this->post($this->url('/slide-images'), $body(), ['Accept' => 'application/json',])->assertUnprocessable();

        $this->assertSame([$message,], $response->json('errors.file'));
        $this->assertSame(0, MassSlideImage::query()->count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    /**
     * @return array<string, array{0: Closure, 1: string}>
     */
    public static function invalidFiles(): array
    {
        $type = 'L\'image doit être un PNG ou un JPEG.';
        $unreadable = 'Cette image est illisible : le fichier est peut-être abîmé. Choisissez-en un autre.';

        return [
            'aucun fichier'          => [fn () => [], 'Choisissez une image.',],
            'texte au lieu de fichier' => [fn () => ['file' => 'fond.png',], 'L\'image n\'a pas pu être envoyée.',],
            'texte nommé .png'       => [fn () => ['file' => self::imageFile('fond.png', 'pas une image', ),], $type,],
            'document PDF'           => [fn () => ['file' => self::imageFile('affiche.pdf', "%PDF-1.4\n% affiche\n"),], $type,],
            'image GIF'              => [fn () => ['file' => self::imageFile('anime.gif', base64_decode(self::GIF)),], $type,],
            'plus de 10 Mo'          => [fn () => ['file' => self::imageFile('lourde.png', self::png(4, 4).str_repeat("\0", 10 * 1024 * 1024)),], 'L\'image ne peut pas dépasser 10 Mo.',],
            'plus de 8000 pixels'    => [fn () => ['file' => self::imageFile('large.png', self::png(8001, 1)),], 'L\'image ne peut pas dépasser 8000 pixels de côté.',],
            // Type reconnu sur le début du fichier, taille illisible : PNG ou JPEG coupé (revue de la PR, qui donnait le message
            // des 8000 pixels)
            'PNG abîmé'              => [fn () => ['file' => self::imageFile('abimee.png', substr(self::png(4, 4), 0, 20)),], $unreadable,],
            'JPEG abîmé'             => [fn () => ['file' => self::imageFile('abimee.jpg', substr(base64_decode(self::JPEG), 0, 20)),], $unreadable,],
        ];
    }

    // 10 Mo tout juste : accepté
    public function test_an_image_of_10_mb_is_accepted(): void
    {
        $png = self::png(4, 4);

        $this->upload('lourde.png', $png.str_repeat("\0", 10 * 1024 * 1024 - strlen($png)))->assertCreated();
    }

    // 8000 pixels de côté tout juste, en largeur comme en hauteur : acceptée, avec la taille lue à la validation
    public function test_an_image_of_8000_pixels_is_accepted(): void
    {
        $this->upload('large.png', self::png(8000, 1))->assertCreated()->assertJsonPath('data.width', 8000)->assertJsonPath('data.height', 1);
        $this->upload('haute.png', self::png(1, 8000))->assertCreated()->assertJsonPath('data.width', 1)->assertJsonPath('data.height', 8000);
    }

    // 100 images par messe au plus : la 101e est refusée et son fichier retiré ; une autre messe a les siennes
    public function test_a_mass_has_at_most_100_images(): void
    {
        foreach (range(1, 100) as $index) {
            $this->imageRow($this->mass);
        }

        $response = $this->upload('fond.png', self::png(4, 4))->assertUnprocessable();

        $this->assertSame([self::FULL,], $response->json('errors.file'));
        $this->assertSame(100, MassSlideImage::query()->count());
        $this->assertSame([], $this->disk()->allFiles());
        $this->upload('fond.png', self::png(4, 4), $this->createMass($this->member, '2026-12-06'))->assertCreated();
    }

    // Les images qu'aucune diapositive n'utilise comptent dans les 100 (revue de la PR) : la limite borne ce que la messe garde
    // sur le disque, et le message dit quand elles libèrent leur place. L'envoi ne les retire pas lui-même (« Annuler » peut
    // encore remettre une image retirée) ; l'ouverture des diapositives, un jour après leur envoi, les retire, et l'envoi
    // suivant passe. Les images posées restent
    public function test_unused_images_free_their_place_at_the_opening_a_day_after_their_upload(): void
    {
        $slides = $this->openSlides();
        $images = array_map(fn () => $this->imageRow($this->mass), range(1, 100));
        $placed = [$images[0]->uuid, $images[1]->uuid,];
        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => [
            self::imageObject('photo', $placed[0]),
            self::imageObject('logo', $placed[1], ['x' => 600,]),
        ],])->assertOk();

        $this->assertSame([self::FULL,], $this->upload('fond.png', self::png(4, 4))->assertUnprocessable()->json('errors.file'));

        $this->travel(25)->hours();

        $this->assertSame([self::FULL,], $this->upload('fond.png', self::png(4, 4))->assertUnprocessable()->json('errors.file'));
        $this->assertSame(100, MassSlideImage::query()->count());

        $this->getJson($this->url('/slides'))->assertOk();

        $this->assertSame($placed, MassSlideImage::query()->orderBy('id')->pluck('uuid')->all());
        $this->upload('fond.png', self::png(4, 4))->assertCreated();
        $this->assertSame(3, MassSlideImage::query()->count());
    }

    // 30 envois par minute au plus
    public function test_uploads_are_limited_to_30_a_minute(): void
    {
        foreach (range(1, 30) as $index) {
            $this->upload('fond.png', self::png(2, 2))->assertCreated();
        }

        $this->upload('fond.png', self::png(2, 2))->assertTooManyRequests();
    }

    // Compte sans rôle : 403 ; invité : 401 (sans le droit « modifier les messes » : MassSlidesTest)
    public function test_an_account_without_role_or_a_guest_is_refused(): void
    {
        $image = $this->imageRow($this->mass, withFile: true);
        Sanctum::actingAs(User::factory()->create());

        $this->upload('fond.png', self::png(2, 2))->assertForbidden();
        $this->get($this->imageUrl($image->uuid))->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->upload('fond.png', self::png(2, 2))->assertUnauthorized();
        $this->getJson($this->imageUrl($image->uuid))->assertUnauthorized();
        $this->assertSame(1, MassSlideImage::query()->count());
    }

    // Messe inconnue : 404, avant la validation, et aucun fichier rangé
    public function test_an_unknown_mass_is_not_found(): void
    {
        $this->post('/api/masses/'.self::UNKNOWN_UUID.'/slide-images', ['file' => self::imageFile('fond.png', self::png(2, 2)),], ['Accept' => 'application/json',])
            ->assertNotFound();
        $this->post('/api/masses/'.self::UNKNOWN_UUID.'/slide-images', [], ['Accept' => 'application/json',])->assertNotFound();

        $this->assertSame([], $this->disk()->allFiles());
    }

    // Une image ne se lit que par sa messe ; image inconnue, d'une autre messe, adresse qui n'est pas un UUID ou fichier disparu
    // du disque : 404
    public function test_an_image_is_read_only_through_its_mass(): void
    {
        $image = $this->imageRow($this->mass, withFile: true);
        $other = $this->createMass($this->member, '2026-12-06');

        $this->get("/api/masses/{$other->uuid}/slide-images/{$image->uuid}")->assertNotFound();
        $this->get($this->imageUrl(self::UNKNOWN_UUID))->assertNotFound();
        $this->get($this->url('/slide-images/fond.png'))->assertNotFound();
        $this->get($this->imageUrl($image->uuid))->assertOk();

        $this->disk()->delete($image->path);

        $this->get($this->imageUrl($image->uuid))->assertNotFound();
    }

    // Une image et une forme posées sur une diapositive : enregistrées à leur forme (les clés de leur type dans l'ordre du
    // gabarit, UUID et couleur en minuscules ; les clés d'un autre type ignorées), relues telles quelles ; la diapositive
    // générée devient retouchée
    public function test_image_and_shape_objects_are_saved(): void
    {
        $uuid = $this->upload('fond.png', self::png(40, 20))->json('data.uuid');
        $slide = $this->openSlides()[0];
        $objects = [
            ...$slide['objects'],
            array_merge(self::imageObject('photo', strtoupper($uuid)), ['font' => 'Arial', 'text' => 'ignoré', 'color' => 'rouge',]),
            array_merge(self::shapeObject('bandeau', ['shape' => 'ellipse', 'color' => '#E7C766',]), ['text' => 'ignoré', 'image' => 'x',]),
        ];

        $after = $this->putJson($this->slideUrl($slide['uuid']), ['objects' => $objects,])->assertOk()->json('data.0');

        $this->assertSame($slide['uuid'], $after['uuid']);
        $this->assertTrue($after['retouched']);
        $this->assertSame([
            ...$slide['objects'],
            ['id' => 'photo', 'type' => 'image', 'x' => 100, 'y' => 100, 'width' => 400, 'height' => 300, 'image' => $uuid,],
            ['id' => 'bandeau', 'type' => 'shape', 'x' => 0, 'y' => 600, 'width' => 1280, 'height' => 120, 'shape' => 'ellipse', 'color' => '#e7c766',],
        ], $after['objects']);
        $this->assertSame($after, $this->getJson($this->url('/slides'))->assertOk()->json('data.0'));
    }

    // Une diapositive ajoutée (KAN-126 : « Nouvelle diapositive », « Dupliquer ») peut porter des images et des formes
    public function test_an_added_slide_can_carry_an_image_and_a_shape(): void
    {
        $uuid = $this->upload('fond.png', self::png(40, 20))->json('data.uuid');
        $this->openSlides();
        $objects = [self::shapeObject('fond', ['y' => 0, 'height' => 720,]), self::imageObject('photo', $uuid),];

        $response = $this->postJson($this->url('/slides'), ['after' => null, 'objects' => $objects,])->assertCreated();

        $this->assertSame($response->json('meta.slide'), $response->json('data.0.uuid'));
        $this->assertSame($objects, $response->json('data.0.objects'));
    }

    // Un objet image doit citer une image de la messe : inconnue ou d'une autre messe, 422 sur son image, rien n'est enregistré
    public function test_an_image_of_another_mass_or_unknown_is_refused(): void
    {
        $slides = $this->openSlides();
        $foreign = $this->imageRow($this->createMass($this->member, '2026-12-06'));

        foreach ([$foreign->uuid, self::UNKNOWN_UUID,] as $uuid) {
            $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => [...$slides[0]['objects'], self::imageObject('photo', $uuid),],])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['objects.2.image' => self::UNAVAILABLE,]);
            $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [self::imageObject('photo', $uuid),],])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['objects.0.image' => self::UNAVAILABLE,]);
        }

        $this->assertSame($slides, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    // Image ou forme mal décrite : 422 sur la clé en cause, rien n'est enregistré
    #[DataProvider('invalidObjects')]
    public function test_an_invalid_image_or_shape_is_refused(array $object, string $key, string $message): void
    {
        $slides = $this->openSlides();

        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => [$object,],])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$key => $message,]);

        $this->assertSame($slides, $this->getJson($this->url('/slides'))->assertOk()->json('data'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidObjects(): array
    {
        $image = 'L\'image de cet objet est invalide.';
        $shape = 'La forme doit être un rectangle ou une ellipse.';
        $color = 'La couleur doit être au format #rrggbb.';
        $without = fn (array $object, string $key) => array_diff_key($object, [$key => true,]);

        return [
            'image sans son UUID'      => [$without(self::imageObject('photo', self::UNKNOWN_UUID), 'image'), 'objects.0.image', $image,],
            'image nommée'             => [self::imageObject('photo', 'fond.png'), 'objects.0.image', $image,],
            'image en nombre'          => [self::imageObject('photo', '12'), 'objects.0.image', $image,],
            'image qui dépasse'        => [self::imageObject('photo', self::UNKNOWN_UUID, ['x' => 1000,]), 'objects.0', 'Cet objet dépasse de la diapositive.',],
            'image de hauteur nulle'   => [self::imageObject('photo', self::UNKNOWN_UUID, ['height' => 0,]), 'objects.0.height', 'La hauteur de cet objet est invalide.',],
            'forme absente'            => [$without(self::shapeObject('bandeau'), 'shape'), 'objects.0.shape', $shape,],
            'triangle'                 => [self::shapeObject('bandeau', ['shape' => 'triangle',]), 'objects.0.shape', $shape,],
            'forme sans couleur'       => [$without(self::shapeObject('bandeau'), 'color'), 'objects.0.color', $color,],
            'forme de couleur nommée'  => [self::shapeObject('bandeau', ['color' => 'red',]), 'objects.0.color', $color,],
            'forme en position texte'  => [self::shapeObject('bandeau', ['x' => '0',]), 'objects.0.x', 'La position de cet objet est invalide.',],
        ];
    }

    // À l'ouverture de l'écran, une image qu'aucune diapositive ne cite, envoyée depuis plus de 24 heures, est retirée avec son
    // fichier ; une image envoyée depuis moins longtemps reste (l'éditeur la pose sur sa diapositive juste après l'envoi, et
    // cet enregistrement peut attendre le retour du réseau)
    public function test_an_image_no_slide_cites_is_removed_at_the_next_opening(): void
    {
        $this->openSlides();
        $this->upload('ancienne.png', self::png(2, 2))->assertCreated();
        $this->travel(23)->hours();
        $recent = $this->upload('recente.png', self::png(3, 3))->assertCreated()->json('data.uuid');
        $this->travel(2)->hours();

        $this->getJson($this->url('/slides'))->assertOk();

        $image = MassSlideImage::query()->sole();
        $this->assertSame($recent, $image->uuid);
        $this->assertSame([$image->path,], $this->disk()->allFiles());
    }

    // Borne du délai (revue de la PR) : envoyée depuis 24 heures moins une seconde, puis 24 heures tout juste, l'image reste ;
    // une seconde plus tard, elle part. Heure figée sur une seconde pleine : l'heure d'envoi est rangée sans ses fractions
    public function test_an_unused_image_is_kept_until_24_hours_after_its_upload(): void
    {
        $this->freezeSecond();
        $this->openSlides();
        $uuid = $this->upload('fond.png', self::png(2, 2))->assertCreated()->json('data.uuid');

        $this->travel(24 * 3600 - 1)->seconds();
        $this->getJson($this->url('/slides'))->assertOk();
        $this->assertSame([$uuid,], MassSlideImage::query()->pluck('uuid')->all());

        $this->travel(1)->seconds();
        $this->getJson($this->url('/slides'))->assertOk();
        $this->assertSame([$uuid,], MassSlideImage::query()->pluck('uuid')->all());
        $this->assertCount(1, $this->disk()->allFiles());

        $this->travel(1)->seconds();
        $this->getJson($this->url('/slides'))->assertOk();
        $this->assertSame(0, MassSlideImage::query()->count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    // Une image citée par une diapositive, ou par une diapositive générée en corbeille (« Annuler » peut la remettre), reste ;
    // celle d'une diapositive ajoutée puis supprimée part avec elle, à la même ouverture (la corbeille ne la garde pas)
    public function test_an_image_cited_by_a_slide_or_by_the_trash_is_kept(): void
    {
        $slides = $this->openSlides();
        [$onSlide, $inTrash, $onAdded] = array_map(
            fn (int $side) => $this->upload('fond.png', self::png($side, $side))->assertCreated()->json('data.uuid'),
            [2, 3, 4,],
        );
        $this->putJson($this->slideUrl($slides[0]['uuid']), ['objects' => [self::imageObject('photo', $onSlide),],])->assertOk();
        $this->putJson($this->slideUrl($slides[1]['uuid']), ['objects' => [self::imageObject('photo', $inTrash),],])->assertOk();
        $this->deleteJson($this->slideUrl($slides[1]['uuid']))->assertOk();
        $added = $this->postJson($this->url('/slides'), ['after' => null, 'objects' => [self::imageObject('photo', $onAdded),],])
            ->assertCreated()
            ->json('meta.slide');
        $this->deleteJson($this->slideUrl($added))->assertOk();
        $this->travel(25)->hours();

        $this->getJson($this->url('/slides'))->assertOk();

        $kept = MassSlideImage::query()->orderBy('id')->get();
        $this->assertSame([$onSlide, $inTrash,], $kept->pluck('uuid')->all());
        $this->assertEqualsCanonicalizing($kept->pluck('path')->all(), $this->disk()->allFiles());
    }

    // Une image que seule cite une diapositive en corbeille part à l'ouverture qui vide la corbeille (revue de la PR) : la
    // diapositive retirée pour de bon d'abord, puis l'image qu'elle était seule à citer. Tant que la source de la diapositive
    // existe, la corbeille la garde, et l'image avec elle
    public function test_an_image_cited_only_by_the_emptied_trash_goes_at_the_same_opening(): void
    {
        $song = $this->venezDivinMessie();
        $this->assignSong($this->mass, 'Chant d\'entrée', $song);
        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $uuid = $this->upload('fond.png', self::png(2, 2))->assertCreated()->json('data.uuid');
        $this->putJson($this->slideUrl($slides[1]['uuid']), ['objects' => [self::imageObject('photo', $uuid),],])->assertOk();
        $this->deleteJson($this->slideUrl($slides[1]['uuid']))->assertOk();
        $this->travel(25)->hours();

        $this->getJson($this->url('/slides'))->assertOk();

        $this->assertSame(1, MassSlide::onlyTrashed()->where('uuid', $slides[1]['uuid'])->count());
        $this->assertSame([$uuid,], MassSlideImage::query()->pluck('uuid')->all());

        // Le premier couplet décoché : sa diapositive n'a plus de source
        [$chorus, $verse1, $verse2, $verse3] = $song->sections->all();
        $this->orderSections($this->mass, 'Chant d\'entrée', [[$chorus, true,], [$verse1, false,], [$verse2, true,], [$verse3, true,],]);

        $this->getJson($this->url('/slides'))->assertOk();

        $this->assertSame(0, MassSlide::withTrashed()->where('uuid', $slides[1]['uuid'])->count());
        $this->assertSame(0, MassSlideImage::query()->count());
        $this->assertSame([], $this->disk()->allFiles());
    }

    // Supprimer la messe retire ses images et leurs fichiers ; ceux d'une autre messe restent
    public function test_deleting_the_mass_removes_its_images(): void
    {
        $this->upload('fond.png', self::png(2, 2))->assertCreated();
        $other = $this->createMass($this->member, '2026-12-06');
        $theirs = $this->upload('fond.png', self::png(3, 3), $other)->assertCreated()->json('data.uuid');

        $this->deleteJson($this->url(''))->assertNoContent();

        $image = MassSlideImage::query()->sole();
        $this->assertSame($theirs, $image->uuid);
        $this->assertSame([$image->path,], $this->disk()->allFiles());
    }

    // Suppression annulée par une transaction englobante : images et fichiers restent ; les fichiers ne partent qu'une fois la
    // suppression validée
    public function test_the_files_go_only_once_the_deletion_is_committed(): void
    {
        $this->upload('fond.png', self::png(2, 2))->assertCreated();
        $path = MassSlideImage::query()->value('path');

        try {
            DB::transaction(function () {
                app(DeleteMassAction::class)($this->mass->id);

                throw new RuntimeException('Suppression annulée');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(1, MassSlideImage::query()->count());
        $this->assertTrue($this->disk()->exists($path));

        DB::transaction(fn () => app(DeleteMassAction::class)($this->mass->id));

        $this->assertFalse($this->disk()->exists($path));
    }

    // Un envoi et la suppression de la messe verrouillent la messe : l'un passe avant l'autre
    public function test_upload_and_deletion_lock_the_mass_on_postgresql(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Le verrou FOR UPDATE n\'existe pas sous SQLite : à vérifier sous PostgreSQL (CI).');
        }

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        // Fonction ordinaire : une fonction fléchée recopierait la liste vide au moment de sa création
        $locks = function () use (&$queries): array {
            return array_filter($queries, fn (string $sql) => str_contains($sql, 'from "masses"') && str_contains($sql, 'for update'));
        };

        $this->upload('fond.png', self::png(2, 2))->assertCreated();
        $this->assertCount(1, $locks());

        $this->deleteJson($this->url(''))->assertNoContent();
        $this->assertCount(2, $locks());
    }

    // « Venez, divin Messie » au chant d'entrée : les diapositives générées, ouvertes une première fois
    private function openSlides(): array
    {
        $this->assignSong($this->mass, 'Chant d\'entrée', $this->venezDivinMessie());

        $slides = $this->getJson($this->url('/slides'))->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(2, count($slides));

        return $slides;
    }

    private function upload(string $name, string $content, ?Mass $mass = null): TestResponse
    {
        return $this->post(
            '/api/masses/'.($mass ?? $this->mass)->uuid.'/slide-images',
            ['file' => self::imageFile($name, $content),],
            ['Accept' => 'application/json',],
        );
    }

    // Image rangée directement en base (et sur le disque si demandé), sans passer par l'envoi
    private function imageRow(Mass $mass, bool $withFile = false): MassSlideImage
    {
        $path = 'slide-images/'.$mass->uuid.'/'.Str::random(40).'.png';

        if ($withFile) {
            $this->disk()->put($path, self::png(4, 2));
        }

        return MassSlideImage::create([
            'mass_id'     => $mass->id,
            'path'        => $path,
            'mime'        => 'image/png',
            'width'       => 4,
            'height'      => 2,
            'orientation' => 1,
            'size'        => 100,
        ]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config('kantica.slide_images.disk'));
    }

    private function imageUrl(string $uuid): string
    {
        return $this->url("/slide-images/{$uuid}");
    }

    private function slideUrl(string $uuid): string
    {
        return $this->url("/slides/{$uuid}");
    }

    private function url(string $suffix): string
    {
        return "/api/masses/{$this->mass->uuid}{$suffix}";
    }
}
