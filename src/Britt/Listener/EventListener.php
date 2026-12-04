<?php

declare(strict_types=1);

namespace Britt\Listener;

use Britt\Event\BorderChangeEvent;
use Britt\Main;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\player\PlayerBucketFillEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * @internal
 */
final class EventListener implements Listener{

	public function __construct(private readonly Main $plugin){}

	/**
	 * @priority HIGH
	 */
	public function onPlayerMove(PlayerMoveEvent $event) : void{
		$this->plugin->getBorderGuard()->handleMove($event);
	}

	/**
	 * Stops ender pearls, chorus fruit and teleport commands from taking players outside a border.
	 *
	 * @priority HIGH
	 */
	public function onTeleportAttempt(EntityTeleportEvent $event) : void{
		$this->plugin->getBorderGuard()->handleTeleportEvent($event);
	}

	/**
	 * @priority MONITOR
	 */
	public function onEntityTeleport(EntityTeleportEvent $event) : void{
		$entity = $event->getEntity();
		if($entity instanceof Player){
			$this->plugin->getBorderGuard()->handleTeleport($entity, $event->getFrom(), $event->getTo());
		}
	}

	/**
	 * @priority HIGH
	 */
	public function onRespawn(PlayerRespawnEvent $event) : void{
		$this->plugin->getBorderGuard()->handleRespawn($event);
	}

	public function onDeath(PlayerDeathEvent $event) : void{
		$this->plugin->getBorderGuard()->handleDeath($event);
	}

	// --- Building outside the border -----------------------------------------------------------------

	/**
	 * @priority HIGH
	 */
	public function onBlockPlace(BlockPlaceEvent $event) : void{
		$positions = [];
		foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
			$positions[] = new Vector3($x, $y, $z);
		}
		$player = $event->getPlayer();
		if(!$this->plugin->getBorderGuard()->canBuild($player, $player->getWorld(), $positions)){
			$event->cancel();
		}
	}

	/**
	 * @priority HIGH
	 */
	public function onBlockBreakAttempt(BlockBreakEvent $event) : void{
		$position = $event->getBlock()->getPosition();
		if(!$this->plugin->getBorderGuard()->canBuild($event->getPlayer(), $position->getWorld(), [$position])){
			$event->cancel();
		}
	}

	/**
	 * @priority HIGH
	 */
	public function onInteractAttempt(PlayerInteractEvent $event) : void{
		$position = $event->getBlock()->getPosition();
		if(!$this->plugin->getBorderGuard()->canBuild($event->getPlayer(), $position->getWorld(), [$position])){
			$event->cancel();
		}
	}

	/**
	 * @priority HIGH
	 */
	public function onBucketEmpty(PlayerBucketEmptyEvent $event) : void{
		$clicked = $event->getBlockClicked();
		$position = $clicked->getPosition();
		if(!$this->plugin->getBorderGuard()->canBuild($event->getPlayer(), $position->getWorld(), [$position, $clicked->getSide($event->getBlockFace())->getPosition()])){
			$event->cancel();
		}
	}

	/**
	 * @priority HIGH
	 */
	public function onBucketFill(PlayerBucketFillEvent $event) : void{
		$clicked = $event->getBlockClicked();
		$position = $clicked->getPosition();
		if(!$this->plugin->getBorderGuard()->canBuild($event->getPlayer(), $position->getWorld(), [$position, $clicked->getSide($event->getBlockFace())->getPosition()])){
			$event->cancel();
		}
	}

	// --- Wall repairs --------------------------------------------------------------------------------

	/**
	 * @priority MONITOR
	 * @handleCancelled
	 */
	public function onPlayerInteract(PlayerInteractEvent $event) : void{
		$this->plugin->getBorderGuard()->handleBlockInteraction($event->getPlayer(), $event->getBlock()->getPosition());
	}

	/**
	 * @priority MONITOR
	 * @handleCancelled
	 */
	public function onBlockBreak(BlockBreakEvent $event) : void{
		$this->plugin->getBorderGuard()->handleBlockInteraction($event->getPlayer(), $event->getBlock()->getPosition());
	}

	// --- Cleanup -------------------------------------------------------------------------------------

	public function onPlayerQuit(PlayerQuitEvent $event) : void{
		$player = $event->getPlayer();
		$this->plugin->getBorderGuard()->removeSession($player);
		$this->plugin->getBorderHud()->removePlayer($player);
	}

	/**
	 * @priority MONITOR
	 */
	public function onWorldUnload(WorldUnloadEvent $event) : void{
		$this->plugin->getPregenerator()->onWorldUnload($event->getWorld());
	}

	/**
	 * @priority MONITOR
	 */
	public function onBorderChange(BorderChangeEvent $event) : void{
		$this->plugin->getBorderGuard()->refreshWorld($event->getBorder()->getWorldName());
	}
}
