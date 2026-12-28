<?php

namespace Tests\Feature\Document\Concerns;

use App\Enums\DocumentKind;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Commission;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;

trait CreatesDocuments
{
    // Compte d'une commission chargée de la documentation : rôle Membre, droit par la commission
    protected function actingAsManager(): User
    {
        $user = $this->account(RoleName::Member);
        $commission = Commission::create(['name' => 'Documentation',]);
        $commission->givePermissionTo(PermissionName::ManageDocuments->value);
        $commission->members()->attach($user);
        Sanctum::actingAs($user);

        return $user;
    }

    protected function actingAsMember(RoleName $role = RoleName::Member): User
    {
        $user = $this->account($role);
        Sanctum::actingAs($user);

        return $user;
    }

    protected function account(RoleName $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }

    protected function category(string $name = 'Vie courante'): DocumentCategory
    {
        return DocumentCategory::firstOrCreate(['name' => $name,]);
    }

    protected function document(string $title = 'Statuts', array $data = []): Document
    {
        return Document::create([
            'title'                => $title,
            'kind'                 => DocumentKind::Written,
            'document_category_id' => $this->category()->id,
            'content'              => self::text('Article premier.'),
            'published_at'         => now(),
            ...$data,
        ])->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    protected static function text(string $text): array
    {
        return self::doc([['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text,],],],]);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    protected static function doc(array $blocks): array
    {
        return ['type' => 'doc', 'content' => $blocks,];
    }

    // Vrai fichier (pas un faux de Laravel, dont le type vient du nom) : le type est lu dans le contenu
    protected static function pdf(string $name = 'statuts.pdf', string $content = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'document');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
