<x-mail::message>
# Bonjour,

Vous avez demandé à réinitialiser le mot de passe de votre compte Kantica. Choisissez-en un nouveau avec le bouton ci-dessous.

<x-mail::button :url="$url">
Choisir un nouveau mot de passe
</x-mail::button>

Ce lien est valable {{ $minutes }} minutes et ne sert qu'une fois.

Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe ne change pas.

<x-mail::subcopy>
Si le bouton ne s'ouvre pas, copiez cette adresse dans votre navigateur : <span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-mail::subcopy>
</x-mail::message>
