<x-mail::message>
# Bonjour,

Un compte {{ $provider }}@if ($email) ({{ $email }})@endif vient d'être lié à votre compte Kantica : il permet désormais de s'y connecter.

<x-mail::button :url="$url">
Voir mes comptes liés
</x-mail::button>

Si vous n'êtes pas à l'origine de cette liaison, quelqu'un d'autre peut entrer dans votre compte : choisissez un nouveau mot de passe avec « Mot de passe oublié » sur l'écran de connexion. Toutes les sessions seront fermées et ce compte {{ $provider }} sera délié.

<x-mail::subcopy>
Si le bouton ne s'ouvre pas, copiez cette adresse dans votre navigateur : <span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-mail::subcopy>
</x-mail::message>
