<?php

namespace App\Enums;

// Ce qui prouve qu'une personne tient le compte Kantica auquel elle lie une identité Google ou Facebook (KAN-2). La preuve est
// donnée avant que le compte soit verrouillé : LinkSocialIdentityAction la relit sur le compte verrouillé
enum SocialLinkProof
{
    // L'adresse et le mot de passe du compte, saisis sur l'écran de retour du fournisseur
    case Password;

    // La session du compte, depuis « Comptes liés »
    case Session;

    // Le fournisseur seul, quand il fait foi pour l'adresse du compte
    case Provider;
}
