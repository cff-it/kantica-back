<?php

namespace Tests\Unit\Support;

use App\Support\SlideDeckZipAdapter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class SlideDeckZipAdapterTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'kantica-test-pptx-');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    // Une image écrite pour chacun de ses dessins n'entre qu'une fois dans l'archive, avec ses octets ; les autres entrées
    // passent telles quelles
    public function test_an_image_written_for_each_of_its_drawings_is_added_once(): void
    {
        $image = random_bytes(4096);

        (new SlideDeckZipAdapter())->open($this->path)
            ->addFromString('ppt/slides/slide1.xml', '<p:sld/>')
            ->addFromString('ppt/media/kantica-image-a.png', $image)
            ->addFromString('ppt/slides/slide2.xml', '<p:sld/>')
            ->addFromString('ppt/media/kantica-image-a.png', $image)
            ->addFromString('ppt/media/kantica-image-b.jpg', 'jpeg')
            ->close();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->path));
        $this->assertSame(
            ['ppt/slides/slide1.xml', 'ppt/media/kantica-image-a.png', 'ppt/slides/slide2.xml', 'ppt/media/kantica-image-b.jpg',],
            array_map(fn (int $index) => $zip->getNameIndex($index), range(0, $zip->numFiles - 1)),
        );
        $this->assertSame($image, $zip->getFromName('ppt/media/kantica-image-a.png'));
        $this->assertSame('jpeg', $zip->getFromName('ppt/media/kantica-image-b.jpg'));
        $this->assertSame('<p:sld/>', $zip->getFromName('ppt/slides/slide2.xml'));
        $zip->close();
    }

    // Une image passe par un fichier temporaire, que l'archive lit à sa fermeture ; il est retiré ensuite
    public function test_the_temporary_file_of_an_image_is_removed_once_the_archive_is_closed(): void
    {
        $before = $this->temporaryImages();
        $zip = (new SlideDeckZipAdapter())->open($this->path)->addFromString('ppt/media/kantica-image-a.png', 'png');

        $this->assertCount(count($before) + 1, $this->temporaryImages());

        $zip->close();

        $this->assertSame($before, $this->temporaryImages());
    }

    // Écriture arrêtée avant la fermeture (erreur pendant le rendu) : rien n'est écrit, et le fichier temporaire est retiré
    public function test_an_archive_never_closed_writes_nothing_and_leaves_no_temporary_file(): void
    {
        $before = $this->temporaryImages();
        $zip = (new SlideDeckZipAdapter())->open($this->path)->addFromString('ppt/media/kantica-image-a.png', 'png');

        unset($zip);

        $this->assertSame($before, $this->temporaryImages());
        clearstatcache();
        $this->assertSame(0, file_exists($this->path) ? filesize($this->path) : 0);
    }

    // Entrée sans compression, comme avec l'adaptateur de PhpPresentation
    public function test_an_entry_can_be_stored_without_compression(): void
    {
        (new SlideDeckZipAdapter())->open($this->path)
            ->addFromString('ppt/slides/slide1.xml', str_repeat('<p:sld/>', 100), false)
            ->addFromString('ppt/media/kantica-image-a.png', str_repeat('png', 100), false)
            ->addFromString('ppt/presentation.xml', str_repeat('<p:presentation/>', 100))
            ->close();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->path));
        $this->assertSame(ZipArchive::CM_STORE, $zip->statName('ppt/slides/slide1.xml')['comp_method']);
        $this->assertSame(ZipArchive::CM_STORE, $zip->statName('ppt/media/kantica-image-a.png')['comp_method']);
        $this->assertSame(ZipArchive::CM_DEFLATE, $zip->statName('ppt/presentation.xml')['comp_method']);
        $zip->close();
    }

    /**
     * @return list<string>
     */
    private function temporaryImages(): array
    {
        return glob(sys_get_temp_dir().'/kantica-pptx-image-*') ?: [];
    }
}
