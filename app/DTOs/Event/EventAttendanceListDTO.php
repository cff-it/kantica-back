<?php

namespace App\DTOs\Event;

use App\Models\Event;
use App\Models\External;
use App\Models\User;
use Illuminate\Support\Collection;

class EventAttendanceListDTO
{
    /**
     * @param  Collection<int, User>  $members  membres actifs, triés par nom puis prénom
     * @param  list<int>  $presentIds  identifiants des membres de la liste présents à l'événement
     * @param  list<int>  $subscribedIds  identifiants des membres inscrits (inscriptions en cours, KAN-121)
     * @param  Collection<int, External>  $externals  externes attendus (invités) ou présents, par nom puis prénom (KAN-121)
     * @param  list<int>  $presentExternalIds  identifiants des externes présents
     * @param  array<int, int>  $guestHosts  identifiant d'un invité => identifiant du membre qui l'invite
     */
    public function __construct(
        public readonly Event $event,
        public readonly Collection $members,
        public readonly array $presentIds,
        public readonly array $subscribedIds = [],
        public readonly Collection $externals = new Collection(),
        public readonly array $presentExternalIds = [],
        public readonly array $guestHosts = [],
    ) {}
}
