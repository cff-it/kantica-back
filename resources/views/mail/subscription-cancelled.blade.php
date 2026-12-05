<x-mail::message>
# Bonjour {{ $managerFirstName }},

{{ $memberName }} a annulé son inscription à « {{ $eventName }} », le {{ $eventDate }}. Son message :

<x-mail::panel>
{{ $cancellationMessage }}
</x-mail::panel>

<x-mail::button :url="$eventUrl">
Voir l'événement
</x-mail::button>

Vous recevez ce message parce que vous êtes responsable de cet événement.
</x-mail::message>
