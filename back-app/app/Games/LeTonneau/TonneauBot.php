<?php

namespace App\Games\LeTonneau;

/**
 * IA du « Tonneau ». Le tonneau s'arrête à (départ + somme des choix) crans, parmi les joueurs
 * encore en jeu. En supposant que chaque autre joueur joue +1 une fois sur deux, l'IA calcule la
 * probabilité que le tonneau s'arrête devant elle avec 0 et avec +1, et prend le choix le plus sûr
 * (au hasard en cas d'égalité). `withMistakes` : parfois un choix au hasard (IA des salons).
 */
class TonneauBot
{
    public function __construct(private readonly float $mistakeRate = 0.0) {}

    public function withMistakes(float $rate): self
    {
        return new self($rate);
    }

    /**
     * @param int $distance crans entre le tonneau et moi (0 = il est devant moi)
     * @param int $alive    joueurs encore en jeu (moi compris)
     */
    public function decide(int $distance, int $alive): int
    {
        if ($alive < 2 || mt_rand() / mt_getrandmax() < $this->mistakeRate) {
            return random_int(0, 1);
        }
        $others = $alive - 1;
        $risk   = [0 => 0.0, 1 => 0.0];
        for ($k = 0; $k <= $others; $k++) {
            $p = $this->binomial($others, $k) / (2 ** $others); // k autres joueurs jouent +1
            foreach ([0, 1] as $mine) {
                if (($k + $mine) % $alive === $distance) {
                    $risk[$mine] += $p;
                }
            }
        }
        if (abs($risk[0] - $risk[1]) < 1e-9) {
            return random_int(0, 1);
        }

        return $risk[0] < $risk[1] ? 0 : 1;
    }

    private function binomial(int $n, int $k): float
    {
        $r = 1.0;
        for ($i = 1; $i <= $k; $i++) {
            $r = $r * ($n - $k + $i) / $i;
        }

        return $r;
    }
}
