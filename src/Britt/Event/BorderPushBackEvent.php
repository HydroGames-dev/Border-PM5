<?php

declare(strict_types=1);

namespace Britt\Event;

use Britt\Border\Border;
use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\player\PlayerEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * Called when a border is about to push a player back inside, either because they tried to cross it
 * or because they are outside it (for example after the border shrank).
 *
 * Cancel this event to let the player through.
 */
final class BorderPushBackEvent extends PlayerEvent implements Cancellable{
	use CancellableTrait;

	public function __construct(
		Player $player,
		private readonly Border $border,
		private readonly Vector3 $position
	){
		$this->player = $player;
	}

	public function getBorder() : Border{
		return $this->border;
	}

	/**
	 * The position outside the border that the player tried to move to, or is currently at.
	 */
	public function getPosition() : Vector3{
		return $this->position->asVector3();
	}
}
