<?php

declare(strict_types=1);

namespace Britt\Listener;

use Britt\Border\BorderGuard;
use Britt\Event\BorderChangeEvent;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;

/**
 * @internal
 */
final class EventListener implements Listener{

	public function __construct(private readonly BorderGuard $guard){}

	/**
	 * @priority HIGH
	 */
	public function onPlayerMove(PlayerMoveEvent $event) : void{
		$this->guard->handleMove($event);
	}

	/**
	 * @priority MONITOR
	 */
	public function onEntityTeleport(EntityTeleportEvent $event) : void{
		$entity = $event->getEntity();
		if($entity instanceof Player){
			$this->guard->handleTeleport($entity, $event->getFrom(), $event->getTo());
		}
	}

	/**
	 * @priority MONITOR
	 * @handleCancelled
	 */
	public function onPlayerInteract(PlayerInteractEvent $event) : void{
		$this->guard->handleBlockInteraction($event->getPlayer(), $event->getBlock()->getPosition());
	}

	/**
	 * @priority MONITOR
	 * @handleCancelled
	 */
	public function onBlockBreak(BlockBreakEvent $event) : void{
		$this->guard->handleBlockInteraction($event->getPlayer(), $event->getBlock()->getPosition());
	}

	public function onPlayerQuit(PlayerQuitEvent $event) : void{
		$this->guard->removeSession($event->getPlayer());
	}

	/**
	 * @priority MONITOR
	 */
	public function onBorderChange(BorderChangeEvent $event) : void{
		$this->guard->refreshWorld($event->getBorder()->getWorldName());
	}
}
