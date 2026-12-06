<?php

namespace App\Enums;

// Ce qu'une demande envoyée à Google ou Facebook doit faire à son retour (KAN-2). Gardé avec le `state` : le retour d'une
// demande de connexion ne peut pas servir à une liaison, ni l'inverse
enum SocialIntent: string
{
    // Se connecter, ou créer son compte, depuis l'écran de connexion ou d'inscription
    case Login = 'login';

    // Lier un compte du fournisseur au compte connecté, depuis « Comptes liés »
    case Link = 'link';
}
