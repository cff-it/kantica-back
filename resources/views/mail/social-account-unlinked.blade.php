<x-mail::message>
# Bonjour,

Le compte {{ $provider }}@if ($email) ({{ $email }})@endif n'est plus lié à votre compte Kantica : il ne permet plus de s'y connecter. Les sessions ouvertes sur vos autres appareils ont été fermées.

Si vous n'êtes pas à l'origine de ce changement, choisissez un nouveau mot de passe avec « Mot de passe oublié » sur l'écran de connexion.
</x-mail::message>
