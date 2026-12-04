<?php

declare(strict_types=1);

namespace Britt\Border;

use Britt\Config\NotificationType;
use Britt\Config\PushBackMode;
use Britt\Config\Settings;
use Britt\Event\BorderPushBackEvent;
use Britt\Main;
use Britt\Util\Format;
use pocketmine\entity\Location;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;
use pocketmine\world\WorldException;
use function count;
use function floor;
use function min;

/**
 * @internal Keeps players inside borders and shows them the border wall.
 */
final class BorderGuard{

	/**
	 * @var PlayerSession[]
	 * @phpstan-var array<int, PlayerSession>
	 */
	private array $sessions = [];

	public function __construct(private readonly Main $plugin){}

	private function settings() : Settings{
		return $this->plugin->getSettings();
	}

	public function getSession(Player $player) : PlayerSession{
		return $this->sessions[$player->getId()] ??= new PlayerSession();
	}

	public function removeSession(Player $player) : void{
		unset($this->sessions[$player->getId()]);
	}

	/**
	 * Returns the border the player has to stay inside in the given world, or null if there is none.
	 */
	public function getActiveBorder(Player $player, World $world) : ?Border{
		$border = $this->plugin->getBorderManager()->getBorder($world);
		if($border === null || !$border->isEnabled() || $player->hasPermission(Main::PERMISSION_BYPASS)){
			return null;
		}
		return $border;
	}

	public function handleMove(PlayerMoveEvent $event) : void{
		$player = $event->getPlayer();
		$to = $event->getTo();
		$world = $to->getWorld();
		$border = $this->getActiveBorder($player, $world);
		if($border === null){
			$session = $this->sessions[$player->getId()] ?? null;
			if($session !== null && count($session->wallBlocks) > 0){
				WallRenderer::clear($player, $session);
			}
			return;
		}

		$from = $event->getFrom();
		if(!$border->contains($to)){
			if(!$this->callPushBackEvent($player, $border, $to)){
				return;
			}
			if($this->settings()->pushBackMode === PushBackMode::KNOCKBACK && $from->getWorld() === $world && $border->contains($from)){
				$event->cancel();
				$this->knockBack($player, $border, $to);
			}else{
				//PocketMine teleports the player to the new destination after the event
				$event->setTo($this->findSafeLocation($border, $to));
			}
			$this->notify($player, $border);
			return;
		}

		$session = $this->getSession($player);
		if(
			!$session->needsRefresh &&
			(int) floor($from->x) === (int) floor($to->x) &&
			(int) floor($from->y) === (int) floor($to->y) &&
			(int) floor($from->z) === (int) floor($to->z)
		){
			return; //still in the same block, so the wall doesn't change
		}
		$this->updateWall($player, $session, $border, $world, $to);
	}

	public function handleTeleport(Player $player, Position $from, Position $to) : void{
		$session = $this->sessions[$player->getId()] ?? null;
		if($session === null){
			return;
		}
		if($from->getWorld() !== $to->getWorld()){
			$session->wallBlocks = [];
			$session->wallWorld = null;
		}
		$session->needsRefresh = true;
	}

	/**
	 * Moves players who are outside their world's border (for example because it shrank) back inside.
	 */
	public function checkPlayers() : void{
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			if(!$player->spawned || !$player->isAlive()){
				continue;
			}
			$location = $player->getLocation();
			$border = $this->getActiveBorder($player, $location->getWorld());
			if($border !== null && !$border->contains($location)){
				$this->pushInside($player, $border);
			}
		}
	}

	/**
	 * Redraws the wall for every player in the world, and moves players who are now outside the border back inside.
	 */
	public function refreshWorld(string $worldName) : void{
		$world = $this->plugin->getServer()->getWorldManager()->getWorldByName($worldName);
		if($world === null){
			return;
		}
		foreach($world->getPlayers() as $player){
			if(!$player->spawned){
				continue;
			}
			$border = $this->getActiveBorder($player, $world);
			if($border === null){
				$session = $this->sessions[$player->getId()] ?? null;
				if($session !== null){
					WallRenderer::clear($player, $session);
				}
				continue;
			}
			if(!$border->contains($player->getPosition()) && $player->isAlive()){
				$this->pushInside($player, $border);
				continue;
			}
			$this->updateWall($player, $this->getSession($player), $border, $world, $player->getPosition());
		}
	}

	public function refreshAll() : void{
		foreach($this->plugin->getServer()->getWorldManager()->getWorlds() as $world){
			$this->refreshWorld($world->getFolderName());
		}
	}

	/**
	 * Removes all fake wall blocks. Called when the plugin is disabled.
	 */
	public function releaseAll() : void{
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			$session = $this->sessions[$player->getId()] ?? null;
			if($session !== null){
				WallRenderer::clear($player, $session);
			}
		}
		$this->sessions = [];
	}

	/**
	 * Teleports a player who is outside a border back inside it.
	 *
	 * @return bool false if a plugin let the player stay outside by cancelling BorderPushBackEvent
	 */
	public function pushInside(Player $player, Border $border) : bool{
		$location = $player->getLocation();
		if(!$this->callPushBackEvent($player, $border, $location)){
			return false;
		}
		$player->teleport($this->findSafeLocation($border, $location));
		$this->notify($player, $border);
		return true;
	}

	/**
	 * Returns a safe spot inside the border near the given location, keeping the player's height when possible.
	 */
	public function findSafeLocation(Border $border, Location $location) : Location{
		$world = $location->getWorld();
		[$x, $z] = $border->clampXZ($location->x, $location->z, $this->settings()->teleportDistance);
		$y = $location->y;
		$blockX = (int) floor($x);
		$blockZ = (int) floor($z);
		if(!$this->isSafe($world, $blockX, (int) floor($y), $blockZ)){
			try{
				$highest = $world->getHighestBlockAt($blockX, $blockZ);
				if($highest !== null){
					$y = $highest + 1;
				}
			}catch(WorldException){
				//ungenerated terrain: keep the current height
			}
		}
		return new Location($x, $y, $z, $world, $location->yaw, $location->pitch);
	}

	/**
	 * Returns a spot to stand on at the centre of the border.
	 */
	public function getCenterLocation(Border $border, World $world) : Location{
		$x = $border->getCenterX();
		$z = $border->getCenterZ();
		try{
			$y = ($world->getHighestBlockAt($x, $z) ?? $world->getSpawnLocation()->getFloorY() - 1) + 1;
		}catch(WorldException){
			$y = $world->getSpawnLocation()->getFloorY();
		}
		return new Location($x + 0.5, $y, $z + 0.5, $world, 0.0, 0.0);
	}

	private function isSafe(World $world, int $x, int $y, int $z) : bool{
		if($y < $world->getMinY() || $y + 1 >= $world->getMaxY()){
			return false;
		}
		return !$world->getBlockAt($x, $y, $z)->isSolid() && !$world->getBlockAt($x, $y + 1, $z)->isSolid();
	}

	private function knockBack(Player $player, Border $border, Vector3 $attempted) : void{
		$strength = $this->settings()->knockbackStrength;
		$direction = $border->getInwardDirection($attempted->x, $attempted->z);
		$player->setMotion(new Vector3($direction->x * $strength, min(0.4, $strength * 0.5), $direction->z * $strength));
	}

	private function callPushBackEvent(Player $player, Border $border, Vector3 $position) : bool{
		$event = new BorderPushBackEvent($player, $border, $position);
		$event->call();
		return !$event->isCancelled();
	}

	private function updateWall(Player $player, PlayerSession $session, Border $border, World $world, Vector3 $position) : void{
		$session->needsRefresh = false;
		$settings = $this->settings();
		$blocks = $settings->wallEnabled ? WallRenderer::calculate($border, $world, $position, $settings) : [];
		if(count($blocks) === 0 && count($session->wallBlocks) === 0){
			return;
		}
		WallRenderer::send($player, $session, $world, $blocks, $border->getWallBlock());
	}

	/**
	 * Tells the player they can't leave the border, at most once per notification cooldown.
	 */
	public function notify(Player $player, Border $border) : void{
		$settings = $this->settings();
		$session = $this->getSession($player);
		$tick = $this->plugin->getServer()->getTick();
		if($tick - $session->lastNotificationTick < $settings->notificationCooldownTicks){
			return;
		}
		$session->lastNotificationTick = $tick;

		$placeholders = Format::placeholders($border);
		$message = $settings->getMessage(Settings::MESSAGE_PUSH_BACK, $placeholders);
		switch($settings->notificationType){
			case NotificationType::TITLE:
				$title = $settings->getMessage(Settings::MESSAGE_PUSH_BACK_TITLE, $placeholders);
				$subtitle = $settings->getMessage(Settings::MESSAGE_PUSH_BACK_SUBTITLE, $placeholders);
				if($title !== "" || $subtitle !== ""){
					//the client only shows a subtitle together with a title
					$player->sendTitle($title !== "" ? $title : " ", $subtitle, 5, 30, 10);
				}
				break;
			case NotificationType::ACTIONBAR:
				if($message !== ""){
					$player->sendActionBarMessage($message);
				}
				break;
			case NotificationType::POPUP:
				if($message !== ""){
					$player->sendPopup($message);
				}
				break;
			case NotificationType::TIP:
				if($message !== ""){
					$player->sendTip($message);
				}
				break;
			case NotificationType::CHAT:
				if($message !== ""){
					$player->sendMessage($settings->prefix . $message);
				}
				break;
			case NotificationType::TOAST:
				if($message !== ""){
					$player->sendToastNotification($settings->getMessage(Settings::MESSAGE_PUSH_BACK_TITLE, $placeholders), $message);
				}
				break;
			case NotificationType::NONE:
				break;
		}

		if($settings->soundEnabled){
			$this->playSound($player, $settings);
		}
	}

	private function playSound(Player $player, Settings $settings) : void{
		$position = $player->getPosition();
		//The packet's properties are set directly instead of using create(), whose parameters change between
		//protocol versions (Axolotl-PM's protocol added four more), so this keeps working across server updates.
		$packet = new PlaySoundPacket();
		$packet->soundName = $settings->soundName;
		$packet->x = $position->x;
		$packet->y = $position->y;
		$packet->z = $position->z;
		$packet->volume = $settings->soundVolume;
		$packet->pitch = $settings->soundPitch;
		$player->getNetworkSession()->sendDataPacket($packet);
	}
}
