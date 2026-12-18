<?php

namespace App\Exceptions;

use RuntimeException;

class FirstManagerAlreadyExistsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Un compte de la gestion sportive existe déjà : le premier gestionnaire ne peut plus être créé par cette commande.');
    }
}
