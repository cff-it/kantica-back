<?php

namespace App\Repositories;

use App\Models\Commission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Commissions de la chorale (KAN-114) : un nom unique, des membres (`commission_user`) et des droits (permissions Spatie de la
 * commission, écrites par PermissionRepository).
 */
class CommissionRepository
{
    // Index unique du nom, posé par la migration 2026_12_04_000003
    public const string NAME_UNIQUE_INDEX = 'commissions_name_unique';

    // Ce que renvoie une commission : ses membres (avec leurs prénoms, pour l'ordre et le nom affiché) et ses droits
    private const array DETAILS = ['members.firstnames', 'permissions',];

    /**
     * Toutes les commissions, par nom sans tenir compte de la casse ni des accents, avec leurs membres et leurs droits : quatre
     * requêtes, quel que soit leur nombre.
     *
     * @return Collection<int, Commission>
     */
    public function all(): Collection
    {
        return Commission::query()
            ->with(self::DETAILS)
            ->get()
            ->sortBy(fn (Commission $commission) => [$this->comparisonKey($commission->name), $commission->id,])
            ->values();
    }

    public function findById(int $id): Commission
    {
        return Commission::findOrFail($id);
    }

    // À appeler dans une transaction : deux changements d'une même commission (nom, membres, droits, suppression) passent
    // l'un après l'autre
    public function findByIdForUpdate(int $id): Commission
    {
        return Commission::lockForUpdate()->findOrFail($id);
    }

    public function create(string $name): Commission
    {
        return $this->withDetails(Commission::create(['name' => $name,]));
    }

    public function rename(Commission $commission, string $name): Commission
    {
        $commission->update(['name' => $name,]);

        return $this->withDetails($commission);
    }

    // Ses membres la quittent (clé étrangère en cascade) et ses droits partent avec elle (trait HasPermissions du modèle)
    public function delete(Commission $commission): void
    {
        $commission->delete();
    }

    /**
     * Remplace les membres de la commission.
     *
     * @param  list<int>  $memberIds
     */
    public function syncMembers(Commission $commission, array $memberIds): void
    {
        $commission->members()->sync($memberIds);
    }

    // Membres et droits relus, pour la réponse
    public function withDetails(Commission $commission): Commission
    {
        return $commission->load(self::DETAILS);
    }

    // Le nom est-il déjà pris, sans tenir compte de la casse ni des accents (« Liturgie », « LITURGIE ») ? Comparaison en PHP,
    // comme les livrets : LOWER() de SQLite ignore les lettres accentuées. Les commissions tiennent en quelques lignes
    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        $key = $this->comparisonKey($name);

        return Commission::query()
            ->when($exceptId !== null, fn ($commissions) => $commissions->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(fn (string $taken) => $this->comparisonKey($taken) === $key);
    }

    // La violation d'unicité vient-elle de l'index du nom ? Son nom sous PostgreSQL, sa colonne sous SQLite
    public function isNameViolation(UniqueConstraintViolationException $exception): bool
    {
        return str_contains($exception->getMessage(), self::NAME_UNIQUE_INDEX)
            || str_contains($exception->getMessage(), 'commissions.name');
    }

    private function comparisonKey(string $name): string
    {
        return Str::ascii(Str::lower(trim($name)));
    }
}
