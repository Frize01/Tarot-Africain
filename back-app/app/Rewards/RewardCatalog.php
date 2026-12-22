<?php

namespace App\Rewards;

use App\Models\Achievement as AchievementRecord;
use App\Models\Game;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};
use LogicException;

/**
 * Catalogue des succès déclarés dans le code : GeneralRewards + un RewardSet par jeu
 * (config('games.rewards')). Il est recopié en base (table achievements) dès qu'il change.
 *
 * Le code décrit les succès (texte et condition). Le reste est en base, réglé dans l'administration :
 * ce que donne chaque succès (titres, cosmétiques), les titres, et les succès spéciaux
 * (achievements.custom : sans condition, attribués à la main).
 */
class RewardCatalog
{
    /** @var Collection<string, Achievement>|null */
    private ?Collection $achievements = null;

    /** @return Collection<string, Achievement> code => succès, dans l'ordre d'affichage */
    public function achievements(): Collection
    {
        if ($this->achievements === null) {
            $sets         = ['' => GeneralRewards::class] + (array) config('games.rewards', []);
            $achievements = [];
            foreach ($sets as $game => $class) {
                /** @var RewardSet $set */
                foreach (app($class)->achievements() as $a) {
                    $achievements[] = $a->placeInCatalog($game ?: null, count($achievements));
                }
            }
            $codes = array_map(fn (Achievement $a) => $a->code, $achievements);
            if ($twice = array_unique(array_diff_assoc($codes, array_unique($codes)))) {
                throw new LogicException('Code de succès déclaré deux fois : ' . implode(', ', $twice));
            }
            $this->achievements = collect($achievements)->keyBy('code');
        }

        return $this->achievements;
    }

    public function achievement(string $code): ?Achievement
    {
        return $this->achievements()->get($code);
    }

    /** Recopie le catalogue en base s'il a changé depuis la dernière fois (à chaque lecture : peu coûteux). */
    public function ensureSynced(): void
    {
        $hash = md5(json_encode([
            $this->achievements()->map(fn (Achievement $a) => $this->row($a) + [$a->getGame()]),
            Game::pluck('id', 'slug'), // un jeu ajouté après coup : ses succès sont rattachés à son id
        ]));
        // v3 : succès seuls (les titres et les liens sont gérés dans l'administration)
        if (Cache::get('rewards:catalog:v3') === $hash && AchievementRecord::where('custom', false)->exists()) {
            return;
        }
        $this->sync();
        Cache::forever('rewards:catalog:v3', $hash);
    }

    public function sync(): void
    {
        $gameIds = Game::pluck('id', 'slug');
        DB::transaction(function () use ($gameIds) {
            foreach ($this->achievements() as $a) {
                AchievementRecord::updateOrCreate(['code' => $a->code], $this->row($a) + [
                    'game_id' => $a->getGame() ? ($gameIds[$a->getGame()] ?? null) : null,
                    'custom'  => false,
                ]);
            }
        });
    }

    /** Succès encore en service : déclaré dans le code, ou succès spécial de l'administration. */
    public function declares(AchievementRecord $record): bool
    {
        return $record->custom || $this->achievement($record->code) !== null;
    }

    private function row(Achievement $a): array
    {
        return [
            'label'       => $a->getLabel(),
            'description' => $a->getDescription(),
            'icon'        => $a->getIcon(),
            'tier'        => $a->getTier(),
            'hidden'      => $a->isHidden(),
            'goal'        => $a->getCondition()?->goal(),
            'sort'        => $a->getSort(),
        ];
    }
}
