<?php

namespace App\Service;

use App\Entity\Battle;
use App\Entity\BattleEvent;
use App\Entity\Combatant;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class BattleEngine
{
    public const ASSAULT_TN = -10;
    public const STANCE_BONUS = [2, 1];
    public const MIN_TOTAL = -50;
    public const MAX_TOTAL = 200;

    private $entityManager;
    private $stats;
    private $dice;

    public function __construct(EntityManagerInterface $entityManager, CharacterStats $stats, DiceRoller $dice)
    {
        $this->entityManager = $entityManager;
        $this->stats = $stats;
        $this->dice = $dice;
    }

    public function current(Battle $battle): ?Combatant
    {
        if (!$battle->isLive() || $battle->getRound() < 1) {
            return null;
        }

        $waiting = array_values(array_filter($battle->getCombatants()->toArray(), function (Combatant $combatant) {
            return !$combatant->isOut() && !$combatant->isPlayed();
        }));

        usort($waiting, function (Combatant $a, Combatant $b) use ($battle) {
            return [$b->getEffectiveInitiative($battle->getRound()), $a->getId()]
                <=> [$a->getEffectiveInitiative($battle->getRound()), $b->getId()];
        });

        return $waiting[0] ?? null;
    }

    public function allowedAttacks(Combatant $combatant, string $stance): int
    {
        if (in_array($stance, [Combatant::STANCE_DODGE, Combatant::STANCE_CENTER], true)) {
            return 0;
        }

        if ($stance === Combatant::STANCE_DEFENSE) {
            return 1;
        }

        return $this->stats->of($combatant)['attacks'];
    }

    public function attackFormula(Combatant $combatant, string $stance): array
    {
        $stats = $this->stats->of($combatant);
        [$rolled, $kept] = $stats['attack'];
        $bonus = 0;

        if ($stance === Combatant::STANCE_ASSAULT) {
            [$rolled, $kept] = [$rolled + self::STANCE_BONUS[0], $kept + self::STANCE_BONUS[1]];
        }

        if ($stance === Combatant::STANCE_DEFENSE) {
            $bonus -= $stats['rings']['air'] + $stats['defense'];
        }

        if ($combatant->isCentered($combatant->getBattle()->getRound())) {
            [$rolled, $kept] = [$rolled + self::STANCE_BONUS[0], $kept + self::STANCE_BONUS[1]];
            $bonus += $stats['rings']['vide'];
        }

        return [$rolled, $kept, $bonus];
    }

    public function dodgeFormula(Combatant $combatant): array
    {
        $stats = $this->stats->of($combatant);

        return [$stats['reflexes'] + $stats['defense'], $stats['reflexes'], $stats['rings']['terre']];
    }

    public function targetNumber(Combatant $combatant): int
    {
        return $combatant->getStanceTn() ?? $this->stats->of($combatant)['nd'];
    }

    public function assertStartable(Battle $battle): void
    {
        foreach ($battle->getCombatants() as $combatant) {
            $message = $this->stats->missingStatsMessage($combatant);

            if ($message !== null) {
                throw new \DomainException($message);
            }
        }

        foreach ([Combatant::SIDE_A, Combatant::SIDE_B] as $side) {
            $standing = array_filter($battle->getSide($side), fn (Combatant $combatant) => !$this->isOutOnSheet($combatant));

            if (empty($standing)) {
                throw new \DomainException(sprintf("Le camp %s n'a aucun personnage en état de combattre.", $side));
            }
        }
    }

    public function start(Battle $battle): void
    {
        $this->expectStatus($battle, [Battle::STATUS_WAITING]);
        $this->assertStartable($battle);

        foreach ($battle->getCombatants() as $combatant) {
            $this->syncOut($combatant);
        }

        $battle->setStatus(Battle::STATUS_STARTED)->setRound(0)->setPhase(Battle::PHASE_STANCES)->setWinnerSide(null);
        $this->record($battle, BattleEvent::STARTED);
    }

    public function openInitiative(Battle $battle): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED]);

        if ($battle->getRound() !== 0 || $battle->getPhase() !== Battle::PHASE_STANCES) {
            throw new \DomainException('Les initiatives sont déjà lancées.');
        }

        $battle->setPhase(Battle::PHASE_INITIATIVE);
        $this->record($battle, BattleEvent::INITIATIVE_OPENED);
        $this->rollAutoInitiatives($battle);
        $this->beginIfReady($battle);
    }

    public function setAutoInitiative(Battle $battle, Combatant $combatant, bool $auto): void
    {
        $this->expectStatus($battle, [Battle::STATUS_WAITING, Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);

        if ($battle->getRound() > 0) {
            throw new \DomainException("L'initiative est déjà tirée.");
        }

        $combatant->setAutoInitiative($auto);

        if ($battle->getStatus() === Battle::STATUS_STARTED && $battle->getPhase() === Battle::PHASE_INITIATIVE) {
            $this->rollAutoInitiatives($battle);
            $this->beginIfReady($battle);
        }
    }

    public function setStance(Battle $battle, Combatant $combatant, string $stance, bool $bypass, $dodgeResult = null): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED]);

        if (!array_key_exists($stance, Combatant::STANCE_LABELS)) {
            throw new \DomainException('Posture inconnue.');
        }

        if (!$bypass && !$this->canChangeStance($battle, $combatant)) {
            throw new \DomainException('La posture se choisit avant les initiatives, puis au tour du personnage à partir du round 2.');
        }

        $this->takeStance($battle, $combatant, $stance, $dodgeResult, !$battle->isQuick());
    }

    public function canChangeStance(Battle $battle, Combatant $combatant): bool
    {
        if ($battle->getStatus() !== Battle::STATUS_STARTED || $combatant->isOut()) {
            return false;
        }

        if ($battle->getRound() === 0) {
            return $battle->getPhase() === Battle::PHASE_STANCES;
        }

        return $battle->getRound() >= 2 && $this->current($battle) === $combatant;
    }

    public function nextTurn(Battle $battle): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED]);
        $current = $this->current($battle);

        if ($battle->getRound() < 1) {
            throw new \DomainException("Aucun tour en cours.");
        }

        if ($current !== null) {
            $current->setPlayed(true);
            $this->record($battle, BattleEvent::TURN_ENDED, ['combatant' => $this->summary($current)]);
        }

        $this->advance($battle);
    }

    public function adjust(Battle $battle, Combatant $combatant, string $field, $delta): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);
        $delta = $this->required($delta, 'Saisissez un nombre.');

        if ($delta === 0) {
            throw new \DomainException('Saisissez un nombre différent de 0.');
        }

        if ($field === 'wounds') {
            $this->adjustWounds($battle, $combatant, $delta);
        } elseif ($field === 'void') {
            $this->adjustVoid($battle, $combatant, $delta);
        } else {
            throw new \DomainException('Valeur non modifiable.');
        }
    }

    public function setInitiative(Battle $battle, Combatant $combatant, $value): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED]);

        if ($battle->getRound() > 0) {
            throw new \DomainException("L'initiative est déjà tirée.");
        }

        if ($battle->getPhase() !== Battle::PHASE_INITIATIVE) {
            throw new \DomainException("Choisissez d'abord les postures, puis lancez les initiatives.");
        }

        if ($combatant->getInitiative() !== null) {
            throw new \DomainException(sprintf("L'initiative de %s est déjà saisie.", $combatant->getPersonnage()->getPrenom()));
        }

        $this->applyInitiative($combatant, $this->dice->manual($this->required($value, "Saisissez le résultat du jet d'initiative.")));
        $this->beginIfReady($battle);
    }

    public function pause(Battle $battle): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED]);
        $battle->setStatus(Battle::STATUS_PAUSED);
        $this->record($battle, BattleEvent::PAUSED);
    }

    public function resume(Battle $battle): void
    {
        $this->expectStatus($battle, [Battle::STATUS_PAUSED]);
        $battle->setStatus(Battle::STATUS_STARTED);
        $this->record($battle, BattleEvent::RESUMED);

        if ($battle->getRound() === 0 && $battle->getPhase() === Battle::PHASE_INITIATIVE) {
            $this->rollAutoInitiatives($battle);
            $this->beginIfReady($battle);
        }
    }

    public function reset(Battle $battle): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);
        $battle->setStatus(Battle::STATUS_WAITING)->setRound(0)->setPhase(null)->setWinnerSide(null);

        foreach ($battle->getCombatants() as $combatant) {
            $combatant
                ->setInitiative(null)
                ->setStance(Combatant::STANCE_ATTACK)
                ->setStanceTn(null)
                ->setPlayed(false)
                ->setCenterRound(null);
            $this->syncOut($combatant);
        }

        $this->record($battle, BattleEvent::RESET);
    }

    public function end(Battle $battle, ?string $winner): void
    {
        $this->expectStatus($battle, [Battle::STATUS_WAITING, Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);

        if (!in_array($winner, [Combatant::SIDE_A, Combatant::SIDE_B, Battle::WINNER_NONE], true)) {
            throw new \DomainException('Vainqueur inconnu.');
        }

        $battle->setStatus(Battle::STATUS_FINISHED)->setWinnerSide($winner);
        $this->record($battle, BattleEvent::ENDED, ['side' => $winner]);
    }

    public function setMode(Battle $battle, string $mode): void
    {
        $this->expectStatus($battle, [Battle::STATUS_WAITING, Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);

        if (!array_key_exists($mode, Battle::MODE_LABELS)) {
            throw new \DomainException('Mode inconnu.');
        }

        $battle->setMode($mode);
        $this->record($battle, BattleEvent::MODE_CHANGED, ['mode' => $mode, 'label' => Battle::MODE_LABELS[$mode]]);
    }

    public function setPlayMode(Battle $battle, string $playMode): void
    {
        $this->expectStatus($battle, [Battle::STATUS_WAITING, Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);

        if (!array_key_exists($playMode, Battle::PLAY_LABELS)) {
            throw new \DomainException('Mode de combat inconnu.');
        }

        $battle->setPlayMode($playMode);
        $this->record($battle, BattleEvent::MODE_CHANGED, ['kind' => 'play', 'mode' => $playMode, 'label' => Battle::PLAY_LABELS[$playMode]]);
    }

    public function expectTurn(Battle $battle, Combatant $actor, int $round): void
    {
        if ($battle->getRound() !== $round || $actor->isPlayed()) {
            throw new \DomainException(sprintf('Le tour de %s a déjà été joué.', $actor->getPersonnage()->getPrenom()));
        }
    }

    public function playTurn(Battle $battle, Combatant $actor, string $stance, array $targetIds, array $manual = []): void
    {
        $this->expectStatus($battle, [Battle::STATUS_STARTED]);

        if ($battle->isQuick()) {
            throw new \DomainException("Le mode rapide ne joue pas les attaques : saisissez les dégâts, puis passez au tour suivant.");
        }

        if ($this->current($battle) !== $actor) {
            throw new \DomainException("Ce n'est pas le tour de ce personnage.");
        }

        if ($battle->getRound() === 1) {
            $stance = $actor->getStance();
        }

        if (!array_key_exists($stance, Combatant::STANCE_LABELS)) {
            throw new \DomainException('Posture inconnue.');
        }

        $targets = $this->targets($battle, $actor, $stance, $targetIds);
        $this->lockSheets($targets);
        $attackFormula = $this->attackFormula($actor, $stance);
        $attacks = is_array($manual['attacks'] ?? null) ? $manual['attacks'] : [];

        if ($battle->getRound() !== 1) {
            $this->takeStance($battle, $actor, $stance, $manual['dodge'] ?? null);
        }

        foreach ($targets as $index => $target) {
            $this->attack($battle, $actor, $target, $attackFormula, $index + 1, is_array($attacks[$index] ?? null) ? $attacks[$index] : []);
        }

        $actor->setPlayed(true);
        $this->advance($battle);
    }

    public function correct(Battle $battle, Combatant $combatant, string $field, $value): void
    {
        $this->expectStatus($battle, [Battle::STATUS_WAITING, Battle::STATUS_STARTED, Battle::STATUS_PAUSED]);
        $before = $this->current($battle);

        switch ($field) {
            case 'initiative':
                $combatant->setInitiative($value === null || $value === '' ? null : $this->required($value, 'Initiative invalide.'));
                break;
            case 'wounds':
                $combatant->setWounds(max(0, $this->required($value, 'Blessures invalides.')));
                $this->syncOut($combatant);
                break;
            case 'tn':
                $combatant->setStanceTn($value === null || $value === '' ? null : $this->required($value, 'ND invalide.'));
                break;
            case 'out':
                $combatant->setOut((bool) $value);
                break;
            case 'stance':
                if (!is_string($value) || !array_key_exists($value, Combatant::STANCE_LABELS)) {
                    throw new \DomainException('Posture inconnue.');
                }
                $this->holdStance($battle, $combatant, $value);
                break;
            default:
                throw new \DomainException('Valeur non modifiable.');
        }

        $this->record($battle, BattleEvent::CORRECTED, [
            'combatant' => $this->summary($combatant),
            'field' => $field,
            'value' => $value,
        ]);

        if ($battle->getStatus() === Battle::STATUS_STARTED && $battle->getRound() === 0) {
            $this->beginIfReady($battle);
        } else {
            $this->followTurn($battle, $before);
        }
    }

    private function targets(Battle $battle, Combatant $actor, string $stance, array $targetIds): array
    {
        $targetIds = array_values(array_filter($targetIds, function ($id) {
            return $id !== null && $id !== '';
        }));

        if (count($targetIds) > $this->allowedAttacks($actor, $stance)) {
            throw new \DomainException('Trop de cibles pour cette posture.');
        }

        return array_map(function ($id) use ($battle, $actor) {
            $target = $battle->getCombatant((int) $id);

            if ($target === null || $target->getSide() === $actor->getSide() || $target->isOut()) {
                throw new \DomainException('Cible invalide.');
            }

            return $target;
        }, $targetIds);
    }

    private function takeStance(Battle $battle, Combatant $actor, string $stance, $dodgeResult, bool $requireDodge = true): void
    {
        $stats = $this->stats->of($actor);
        $tn = $stats['nd'];
        $dodge = null;

        if ($stance === Combatant::STANCE_ASSAULT) {
            $tn += self::ASSAULT_TN;
        } elseif ($stance === Combatant::STANCE_DEFENSE) {
            $tn += $stats['rings']['air'] + $stats['defense'];
        } elseif ($stance === Combatant::STANCE_DODGE) {
            [$rolled, $kept, $bonus] = $this->dodgeFormula($actor);

            if (!$battle->isManual()) {
                $dodge = $this->dice->roll($rolled, $kept);
            } elseif ($requireDodge || ($dodgeResult !== null && $dodgeResult !== '')) {
                $dodge = $this->dice->manual($this->required($dodgeResult, "Saisissez le résultat du jet d'Esquive."));
            }

            $tn += $dodge === null ? 0 : $dodge['total'] + $bonus;
        }

        $actor->setStanceTn($tn);
        $this->holdStance($battle, $actor, $stance);

        $this->record($battle, BattleEvent::STANCE_CHANGED, [
            'combatant' => $this->summary($actor),
            'stance' => $stance,
            'label' => Combatant::STANCE_LABELS[$stance],
            'tn' => $tn,
            'roll' => $dodge,
        ]);
    }

    private function holdStance(Battle $battle, Combatant $combatant, string $stance): void
    {
        $combatant->setStance($stance);

        if ($stance === Combatant::STANCE_CENTER) {
            $combatant->setCenterRound(max($battle->getRound(), 1) + 1);
        } elseif ($combatant->getCenterRound() > $battle->getRound()) {
            $combatant->setCenterRound(null);
        }
    }

    private function attack(Battle $battle, Combatant $attacker, Combatant $target, array $formula, int $nth, array $manual): void
    {
        if ($target->isOut()) {
            return;
        }

        [$rolled, $kept, $bonus] = $formula;
        $roll = $battle->isManual()
            ? $this->dice->manual($this->required($manual['attack'] ?? null, "Saisissez le résultat du jet d'attaque."))
            : $this->dice->roll($rolled, $kept, $bonus);
        $tn = $this->targetNumber($target);
        $hit = $roll['total'] >= $tn;

        $this->record($battle, $hit ? BattleEvent::ATTACK_HIT : BattleEvent::ATTACK_MISSED, [
            'attacker' => $this->summary($attacker),
            'target' => $this->summary($target),
            'roll' => $roll,
            'tn' => $tn,
            'nth' => $nth,
        ]);

        if ($hit) {
            $this->damage($battle, $attacker, $target, $manual['damage'] ?? null);
        }
    }

    private function damage(Battle $battle, Combatant $attacker, Combatant $target, $manualDamage): void
    {
        [$rolled, $kept] = $this->stats->of($attacker)['damage'];
        $roll = $battle->isManual()
            ? $this->dice->manual($this->required($manualDamage, 'Saisissez le résultat du jet de dégâts.'))
            : $this->dice->roll($rolled, $kept);
        $reduction = $this->stats->of($target)['reduction'];
        $dealt = max(0, $roll['total'] - $reduction);

        $target->setWounds($target->getWounds() + $dealt);
        $level = $this->stats->of($target)['woundLevel'];

        $this->record($battle, BattleEvent::DAMAGE_DEALT, [
            'attacker' => $this->summary($attacker),
            'target' => $this->summary($target),
            'roll' => $roll,
            'reduction' => $reduction,
            'dealt' => $dealt,
            'wounds' => $target->getWounds(),
            'level' => $level['label'],
            'woundLevel' => $level,
        ]);

        if ($level['out'] && !$target->isOut()) {
            $target->setOut(true);
            $this->record($battle, BattleEvent::KNOCKED_OUT, ['combatant' => $this->summary($target)]);
        }
    }

    private function advance(Battle $battle): void
    {
        if ($this->declareVictory($battle)) {
            return;
        }

        if ($this->current($battle) === null) {
            $battle->setRound($battle->getRound() + 1);

            foreach ($battle->getCombatants() as $combatant) {
                $combatant->setPlayed(false);
            }

            $this->record($battle, BattleEvent::ROUND_STARTED, ['round' => $battle->getRound()]);
        }

        $this->announceTurn($battle);
    }

    private function declareVictory(Battle $battle): bool
    {
        foreach ([Combatant::SIDE_A => Combatant::SIDE_B, Combatant::SIDE_B => Combatant::SIDE_A] as $side => $winner) {
            if (empty($this->standing($battle, $side))) {
                $battle->setStatus(Battle::STATUS_FINISHED)->setWinnerSide($winner);
                $this->record($battle, BattleEvent::VICTORY, ['side' => $winner]);

                return true;
            }
        }

        return false;
    }

    private function beginIfReady(Battle $battle): void
    {
        if ($battle->getPhase() !== Battle::PHASE_INITIATIVE) {
            return;
        }

        foreach ($battle->getCombatants() as $combatant) {
            if ($combatant->getInitiative() === null && !$combatant->isOut()) {
                return;
            }
        }

        $battle->setRound(1)->setPhase(null);
        $this->record($battle, BattleEvent::ROUND_STARTED, ['round' => 1]);
        $this->announceTurn($battle);
    }

    private function announceTurn(Battle $battle): void
    {
        $current = $this->current($battle);

        if ($current !== null) {
            $this->record($battle, BattleEvent::TURN_STARTED, ['combatant' => $this->summary($current)]);
        }
    }

    private function adjustWounds(Battle $battle, Combatant $combatant, int $delta): void
    {
        $before = $this->current($battle);
        $wasOut = $combatant->isOut();
        $combatant->setWounds(max(0, $combatant->getWounds() + $delta));
        $this->syncOut($combatant);
        $stats = $this->stats->of($combatant);

        $this->record($battle, BattleEvent::WOUNDS_ADJUSTED, [
            'combatant' => $this->summary($combatant),
            'delta' => $delta,
            'wounds' => $stats['wounds'],
            'level' => $stats['woundLevel']['label'],
            'woundLevel' => $stats['woundLevel'],
        ]);

        if ($combatant->isOut() && !$wasOut) {
            $this->record($battle, BattleEvent::KNOCKED_OUT, ['combatant' => $this->summary($combatant)]);
        }

        $this->followTurn($battle, $before);
    }

    private function followTurn(Battle $battle, ?Combatant $before): void
    {
        if ($battle->getStatus() !== Battle::STATUS_STARTED || $battle->getRound() < 1) {
            return;
        }

        if ($this->current($battle) === null) {
            $this->advance($battle);
        } elseif (!$this->declareVictory($battle) && $this->current($battle) !== $before) {
            $this->announceTurn($battle);
        }
    }

    private function adjustVoid(Battle $battle, Combatant $combatant, int $delta): void
    {
        $void = $this->stats->of($combatant)['rings']['vide'];
        $spent = $combatant->getVoidSpent() + $delta;

        if ($spent > $void) {
            throw new \DomainException(sprintf("%s n'a plus de point de Vide.", $combatant->getPersonnage()->getPrenom()));
        }

        if ($spent < 0) {
            throw new \DomainException(sprintf("%s a déjà tous ses points de Vide.", $combatant->getPersonnage()->getPrenom()));
        }

        $combatant->setVoidSpent($spent);
        $this->record($battle, BattleEvent::VOID_ADJUSTED, [
            'combatant' => $this->summary($combatant),
            'delta' => $delta,
            'left' => $void - $spent,
        ]);
    }

    private function rollAutoInitiatives(Battle $battle): void
    {
        foreach ($battle->getCombatants() as $combatant) {
            if ($combatant->hasAutoInitiative() && $combatant->getInitiative() === null && !$combatant->isOut()) {
                [$rolled, $kept, $bonus] = $this->stats->of($combatant)['initiative'];
                $this->applyInitiative($combatant, $this->dice->roll($rolled, $kept, $bonus));
            }
        }
    }

    private function lockSheets(array $targets): void
    {
        $sheets = [];

        foreach ($targets as $target) {
            if ($target->hasSheet()) {
                $sheet = $target->getPersonnage()->getFichePersonnage();
                $sheets[spl_object_id($sheet)] = $sheet;
            }
        }

        foreach ($sheets as $sheet) {
            $this->entityManager->refresh($sheet, LockMode::PESSIMISTIC_WRITE);
        }
    }

    private function standing(Battle $battle, string $side): array
    {
        return array_filter($battle->getSide($side), function (Combatant $combatant) {
            return !$combatant->isOut();
        });
    }

    private function syncOut(Combatant $combatant): void
    {
        $combatant->setOut($this->isOutOnSheet($combatant));
    }

    private function isOutOnSheet(Combatant $combatant): bool
    {
        return $this->stats->of($combatant)['woundLevel']['out'];
    }

    private function applyInitiative(Combatant $combatant, array $roll): void
    {
        $combatant->setInitiative($roll['total']);
        $this->record($combatant->getBattle(), BattleEvent::INITIATIVE_ROLLED, [
            'combatant' => $this->summary($combatant),
            'roll' => $roll,
        ]);
    }

    private function required($value, string $message): int
    {
        if (!is_numeric($value) || (int) $value != $value) {
            throw new \DomainException($message);
        }

        if ($value < self::MIN_TOTAL || $value > self::MAX_TOTAL) {
            throw new \DomainException(sprintf('Le résultat doit être compris entre %d et %d.', self::MIN_TOTAL, self::MAX_TOTAL));
        }

        return (int) $value;
    }

    private function expectStatus(Battle $battle, array $statuses): void
    {
        if (!in_array($battle->getStatus(), $statuses, true)) {
            throw new \DomainException('Action impossible dans cet état du combat.');
        }
    }

    private function summary(Combatant $combatant): array
    {
        return [
            'id' => $combatant->getId(),
            'name' => $combatant->getPersonnage()->getPrenom(),
            'side' => $combatant->getSide(),
        ];
    }

    private function record(Battle $battle, string $type, array $payload = []): void
    {
        $this->entityManager->persist(new BattleEvent($battle, $type, $payload));
    }
}
