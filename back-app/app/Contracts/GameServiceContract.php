<?php

// app/Contracts/GameServiceContract.php
namespace App\Contracts;

interface GameServiceContract
{
    public function setDealer(string $roomId): void;
    public function deal(string $roomId, string $callerId): array;
    public function announce(string $roomId, string $playerId, int $count): bool;
    public function playCard(string $roomId, string $playerId, int $cardId, ?int $excuseValue): void;
    /** Manche à 1 carte : cartes des autres joueurs, visibles par $playerId (vide sinon). */
    public function blindCards(string $roomId, string $playerId): array;
    public function playerView(string $roomId, string $playerId): ?array;
    public function autoPlay(string $roomId, int $turnSeq): void;
    public function onPlayerAway(string $roomId, string $playerId): void;
    public function nextRound(string $roomId, int $round, bool $auto = false): void;
}
