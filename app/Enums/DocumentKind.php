<?php

namespace App\Enums;

// Document rédigé dans l'éditeur de Kantica, ou PDF importé, consultable tel quel
enum DocumentKind: string
{
    case Written = 'written';
    case Imported = 'imported';
}
