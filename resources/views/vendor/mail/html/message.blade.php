{{-- Gabarit des mails Markdown, repris de Laravel (KAN-85) : pied en français (« All rights reserved. » sinon), et logo qui
     mène au front, l'application des membres, plutôt qu'à l'API (`app.url`). --}}
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('kantica.front_url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ config('app.name') }}. Tous droits réservés.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
