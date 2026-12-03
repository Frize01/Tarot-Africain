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
 * Règle : le code définit les conditions ; la base garde le texte d'un succès ou d'un titre modifié depuis
 * l'administration (edited_at), qui n'est alors plus repris du code (resetText() pour y revenir).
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
        if (Cache::get('rewards:catalog') === $hash && AchievementRecord::exists()) {
            return;
        }
        $this->sync();
        Cache::forever('rewards:catalog', $hash);
    }

    public function sync(): void
    {
        $gameIds = Game::pluck('id', 'slug');
        $gameId  = fn (Reward $r) => $r->getGame() ? ($gameIds[$r->getGame()] ?? null) : null;
        // texte modifié dans l'administration : la base a le dernier mot
        $editedAchievements = AchievementRecord::whereNotNull('edited_at')->pluck('code')->flip();
        $editedTitles       = TitleRecord::whereNotNull('edited_at')->pluck('code')->flip();

        DB::transaction(function () use ($gameId, $editedAchievements, $editedTitles) {
            $ids = [];
            foreach ($this->achievements() as $a) {
                $ids[$a->code] = AchievementRecord::updateOrCreate(['code' => $a->code], [
                    'game_id' => $gameId($a),
                    'goal'    => $a->getCondition()->goal(),
                    'sort'    => $a->getSort(),
                ] + (isset($editedAchievements[$a->code]) ? [] : $this->achievementText($a)))->id;
            }
            foreach ($this->titles() as $t) {
                TitleRecord::updateOrCreate(['code' => $t->code], [
                    'game_id'        => $gameId($t),
                    'achievement_id' => $t->unlockedBy() ? $ids[$t->unlockedBy()] : null,
                    'sort'           => $t->getSort(),
                ] + (isset($editedTitles[$t->code]) ? [] : $this->titleText($t)));
            }
        });
    }

    /** Remet le texte d'un succès ou d'un titre modifié dans l'administration à celui du code. */
    public function resetText(AchievementRecord|TitleRecord $record): void
    {
        $record->forceFill(['edited_at' => null])->save();
        $this->sync();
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
        return $this->achievementText($a) + ['goal' => $a->getCondition()->goal(), 'sort' => $a->getSort()];
    }

    private function achievementText(Achievement $a): array
    {
        return [
            'label'       => $a->getLabel(),
            'description' => (string) $a->getDescription(),
            'icon'        => $a->getIcon(),
            'hidden'      => $a->isHidden(),
        ];
    }

    /** Texte d'un titre (le titre d'un succès secret est secret lui aussi). */
    private function titleText(Title $t): array
    {
        return [
            'label'       => $t->getLabel(),
            'description' => $t->getDescription(),
            'hidden'      => $t->isHidden() || (bool) ($t->unlockedBy() && $this->achievement($t->unlockedBy())?->isHidden()),
        ];
    }
}
