<?php

namespace App\Gold;

use RuntimeException;

/** Une dépense dépasse le solde du joueur. */
class InsufficientGold extends RuntimeException
{
    public function __construct(public readonly int $balance, public readonly int $amount)
    {
        parent::__construct("Solde insuffisant : {$balance} pièce(s) pour une dépense de {$amount}.");
    }
}
