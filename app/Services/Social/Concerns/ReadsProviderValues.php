<?php

namespace App\Services\Social\Concerns;

use Illuminate\Support\Str;

// Valeurs lues dans la réponse d'un fournisseur d'identité (KAN-2) : rien n'y est tenu pour acquis, ni le type ni la taille
trait ReadsProviderValues
{
    // Texte nettoyé (espaces et retours à la ligne réduits) et borné à la taille des colonnes ; null s'il est vide ou si la
    // valeur n'est pas un texte
    private function text(mixed $value, int $max = 255): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $text = mb_substr(Str::squish($value), 0, $max);

        return $text === '' ? null : $text;
    }

    // Adresse email ; null si elle est absente, mal formée ou trop longue pour la colonne d'un compte. Les formes rares que PHP
    // accepte (partie locale entre guillemets, `"[cliquez](https://…)"@exemple.com` ; domaine en adresse IP) sont écartées :
    // l'adresse est reprise dans les mails « compte lié », écrits en Markdown, où elle deviendrait un lien
    private function email(mixed $value): ?string
    {
        $email = is_string($value) ? trim($value) : '';

        if ($email === '' || mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return strpbrk($email, '"[]()<>\\') === false ? $email : null;
    }
}
