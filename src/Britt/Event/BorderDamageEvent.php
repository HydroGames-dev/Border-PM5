<?php

declare(strict_types=1);

namespace Britt\Event;

use Britt\Border\Border;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

/**
 * Called when a player outside a border is hurt by it (outside.mode: damage in config.yml).
 * Cancel it, or change the damage, like any other EntityDamageEvent.
 *
 * Like vanilla's border damage, armour doesn't reduce it.
 */
final class BorderDamageEvent extends EntityDamageEvent{

	public function __construct(
		Player $player,
		private readonly Border $border,
		float $damage
	){
		parent::__construct($player, self::CAUSE_SUFFOCATION, $damage);
	}

	public function getBorder() : Border{
		return $this->border;
	}
}
