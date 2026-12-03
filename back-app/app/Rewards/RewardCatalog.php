<?php

namespace App\Rewards;

use App\Models\Achievement as AchievementRecord;
use App\Models\Game;
use App\Models\Title as TitleRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};
use LogicException;

/**
 * Catalogue des succès et titres déclarés dans le code : GeneralRewards + un RewardSet par jeu
 * (config('games.rewards')). Il est recopié en base (tables achievements / titles) dès qu'il change.
 *
 * Le code est la seule source : conditions et texte. Seuls les titres créés dans l'administration
 * (titles.custom) n'existent qu'en base.
 */
class RewardCatalog
{
    /** @var Collection<string, Achievement>|null */
    private ?Collection $achievements = null;

    /** @var Collection<string, Title>|null */
    private ?Collection $titles = null;

    /** @return Collection<string, Achievement> code => succès, dans l'ordre d'affichage */
    public function achievements(): Collection
    {
        $this->load();

        return $this->achievements;
    }

    /** @return Collection<string, Title> code => titre (ceux des succès d'abord, puis les titres seuls) */
    public function titles(): Collection
    {
        $this->load();

        return $this->titles;
    }

    public function achievement(string $code): ?Achievement
    {
        return $this->achievements()->get($code);
    }

    public function title(string $code): ?Title
    {
        return $this->titles()->get($code);
    }

    private function load(): void
    {
        if ($this->achievements !== null) {
            return;
        }

        $sets         = ['' => GeneralRewards::class] + (array) config('games.rewards', []);
        $achievements = [];
        $standalone   = [];
        foreach ($sets as $game => $class) {
            /** @var RewardSet $set */
            $set = app($class);
            foreach ($set->achievements() as $a) {
                $achievements[] = $a->placeInCatalog($game ?: null, count($achievements));
            }
            foreach ($set->titles() as $t) {
                // après les titres des succès, dans l'ordre de déclaration
                $standalone[] = $t->placeInCatalog($game ?: null, 1000 + count($standalone));
            }
        }
        $titles = array_merge(array_filter(array_map(fn (Achievement $a) => $a->getTitle(), $achievements)), $standalone);

        $this->achievements = $this->keyByUniqueCode($achievements, 'succès');
        $this->titles       = $this->keyByUniqueCode($titles, 'titre');
    }

    /** @param Reward[] $rewards */
    private function keyByUniqueCode(array $rewards, string $kind): Collection
    {
        $codes = array_map(fn (Reward $r) => $r->code, $rewards);
        $twice = array_unique(array_diff_assoc($codes, array_unique($codes)));
        if ($twice) {
            throw new LogicException("Code de {$kind} déclaré deux fois : " . implode(', ', $twice));
        }

        return collect($rewards)->keyBy('code');
    }

    /** Recopie le catalogue en base s'il a changé depuis la dernière fois (à chaque lecture : peu coûteux). */
    public function ensureSynced(): void
    {
        $hash = md5(json_encode([
            $this->achievements()->map(fn (Achievement $a) => $this->achievementRow($a) + ['title' => $a->getTitle()?->getLabel()]),
            $this->titles()->map(fn (Title $t) => $this->titleText($t) + [$t->getGame(), $t->getSort()]),
            Game::pluck('id', 'slug'), // un jeu ajouté après coup : ses succès sont rattachés à son id
        ]));
        // v2 : texte toujours repris du code (avant : modifiable dans l'administration) → resynchronise une fois
        if (Cache::get('rewards:catalog:v2') === $hash && AchievementRecord::exists()) {
            return;
        }
        $this->sync();
        Cache::forever('rewards:catalog:v2', $hash);
    }

    public function sync(): void
    {
        $gameIds = Game::pluck('id', 'slug');
        $gameId  = fn (Reward $r) => $r->getGame() ? ($gameIds[$r->getGame()] ?? null) : null;
        DB::transaction(function () use ($gameId) {
            $ids = [];
            foreach ($this->achievements() as $a) {
                $ids[$a->code] = AchievementRecord::updateOrCreate(['code' => $a->code], $this->achievementRow($a) + ['game_id' => $gameId($a)])->id;
            }
            foreach ($this->titles() as $t) {
                TitleRecord::updateOrCreate(['code' => $t->code], $this->titleText($t) + [
                    'game_id'        => $gameId($t),
                    'achievement_id' => $t->unlockedBy() ? $ids[$t->unlockedBy()] : null,
                    'sort'           => $t->getSort(),
                ]);
            }
        });
    }

    /** Succès ou titre encore déclaré dans le code ? */
    public function declares(AchievementRecord|TitleRecord $record): bool
    {
        return $record instanceof AchievementRecord
            ? $this->achievement($record->code) !== null
            : $this->title($record->code) !== null;
    }

    private function achievementRow(Achievement $a): array
    {
        return [
            'label'       => $a->getLabel(),
            'description' => (string) $a->getDescription(),
            'icon'        => $a->getIcon(),
            'hidden'      => $a->isHidden(),
            'goal'        => $a->getCondition()->goal(),
            'sort'        => $a->getSort(),
        ];
    }

    /** Texte d'un titre (le titre d'un succès secret est secret lui aussi). */
    private function titleText(Title $t): array
    {
        return [
            'label'       => $t->getLabel(),
            'description' => $t->getDescription(),
            'hidden'      => $t->isHidden() || (bool) ($t->unlockedBy() && $this->achievement($t->unlockedBy())?->isHidden()),
            'effect'      => $t->getEffect()?->value,
        ];
    }
}
