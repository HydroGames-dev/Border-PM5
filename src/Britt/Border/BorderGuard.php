<?php

declare(strict_types=1);

namespace Britt\Border;

use Britt\Config\NotificationType;
use Britt\Config\OutsideMode;
use Britt\Config\PushBackMode;
use Britt\Config\Settings;
use Britt\Event\BorderDamageEvent;
use Britt\Event\BorderPushBackEvent;
use Britt\Main;
use Britt\Util\Format;
use pocketmine\entity\Location;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\player\Player;
use pocketmine\world\format\Chunk;
use pocketmine\world\Position;
use pocketmine\world\World;
use function abs;
use function count;
use function floor;
use function max;
use function min;

/**
 * @internal Keeps players inside borders, protects the land outside them and shows players the border wall.
 */
final class BorderGuard{

	/**
	 * @var PlayerSession[]
	 * @phpstan-var array<int, PlayerSession>
	 */
	private array $sessions = [];
	/**
	 * Players to bounce back inside on the next tick, with their motion.
	 * @phpstan-var array<int, array{Player, Vector3}>
	 */
	private array $pendingKnockbacks = [];
	/**
	 * Players to teleport further inside on the next tick.
	 * @phpstan-var array<int, Player>
	 */
	private array $pendingTeleports = [];
	/**
	 * Players whose wall needs repairing on the next tick.
	 * @phpstan-var array<int, Player>
	 */
	private array $pendingRepairs = [];

	public function __construct(private readonly Main $plugin){}

	private function settings() : Settings{
		return $this->plugin->getSettings();
	}

	public function getSession(Player $player) : PlayerSession{
		return $this->sessions[$player->getId()] ??= new PlayerSession();
	}

	public function removeSession(Player $player) : void{
		$playerId = $player->getId();
		unset(
			$this->sessions[$playerId],
			$this->pendingKnockbacks[$playerId],
			$this->pendingTeleports[$playerId],
			$this->pendingRepairs[$playerId]
		);
	}

	/**
	 * Returns whether the player can cross the border of the given world (border.bypass or border.bypass.<world>).
	 */
	public static function canBypass(Player $player, string $worldName) : bool{
		return $player->hasPermission(Main::PERMISSION_BYPASS) || $player->hasPermission(Main::PERMISSION_BYPASS . "." . $worldName);
	}

	/**
	 * Returns the border the player has to stay inside in the given world, or null if there is none.
	 */
	public function getActiveBorder(Player $player, World $world) : ?Border{
		$border = $this->plugin->getBorderManager()->getBorder($world);
		if($border === null || !$border->isEnabled() || self::canBypass($player, $world->getFolderName())){
			return null;
		}
		return $border;
	}

	// --- Movement ------------------------------------------------------------------------------------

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
			$fromInside = $from->getWorld() === $world && $border->contains($from);
			if(!$fromInside && $this->settings()->outsideMode === OutsideMode::DAMAGE){
				//already outside: in damage mode, players may walk around (and back in) while they get hurt
				$this->refreshWallIfMoved($player, $border, $world, $from, $to);
				return;
			}
			if(!$this->callPushBackEvent($player, $border, $to)){
				return;
			}
			if($fromInside){
				//Cancelling puts the player back where they came from. Unlike a teleport, other plugins can't prevent it.
				//The knockback or teleport is applied on the next tick, after the client has been reset to that position:
				//sent earlier, the reset would cancel it out.
				$event->cancel();
				$playerId = $player->getId();
				if($this->settings()->pushBackMode === PushBackMode::KNOCKBACK){
					$this->pendingKnockbacks[$playerId] = [$player, $this->getKnockbackMotion($border, $to)];
				}else{
					$this->pendingTeleports[$playerId] = $player;
				}
			}else{
				//already outside (for example the border shrank): PocketMine teleports the player here after the event
				$event->setTo($this->findSafeLocation($border, $to));
			}
			$this->notify($player, $border);
			return;
		}

		$this->refreshWallIfMoved($player, $border, $world, $from, $to);
	}

	private function refreshWallIfMoved(Player $player, Border $border, World $world, Vector3 $from, Vector3 $to) : void{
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

	/**
	 * Stops teleports that would take a player outside a border (ender pearls, chorus fruit, commands...), and puts
	 * players who arrive from another world outside its border inside instead.
	 */
	public function handleTeleportEvent(EntityTeleportEvent $event) : void{
		$player = $event->getEntity();
		if(!$player instanceof Player || !$this->settings()->protectTeleports){
			return;
		}
		$from = $event->getFrom();
		$to = $event->getTo();
		$border = $this->getActiveBorder($player, $to->getWorld());
		if($border === null || $border->contains($to)){
			return;
		}
		if($from->getWorld() !== $to->getWorld()){
			$location = $player->getLocation();
			$event->setTo($this->findSafeLocation($border, Location::fromObject($to, $to->getWorld(), $location->yaw, $location->pitch)));
		}elseif($border->contains($from)){
			$event->cancel();
			$this->notifyProtection($player, "protection.teleport");
		}
	}

	/**
	 * Called after a player teleported.
	 */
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
	 * Makes players respawn inside the border if their spawn point is outside it.
	 */
	public function handleRespawn(PlayerRespawnEvent $event) : void{
		$player = $event->getPlayer();
		$position = $event->getRespawnPosition();
		$border = $this->getActiveBorder($player, $position->getWorld());
		if($border !== null && !$border->containsColumn($position->getFloorX(), $position->getFloorZ())){
			$safe = $this->findSafeLocation($border, Location::fromObject($position, $position->getWorld()));
			//PocketMine adds 0.5 to the respawn position to put players in the middle of the block
			$event->setRespawnPosition(new Position(floor($safe->x), $safe->y, floor($safe->z), $safe->getWorld()));
		}
	}

	public function handleDeath(PlayerDeathEvent $event) : void{
		$player = $event->getPlayer();
		if($player->getLastDamageCause() instanceof BorderDamageEvent){
			$message = $this->plugin->getLang()->tr(null, "outside.death", ["player" => $player->getDisplayName()]);
			if($message !== ""){
				$event->setDeathMessage($message);
			}
		}
	}

	// --- Protection ----------------------------------------------------------------------------------

	/**
	 * Returns whether the player may place, break or use blocks at the given positions. If not, they are told why.
	 *
	 * @param Vector3[] $positions
	 */
	public function canBuild(Player $player, World $world, array $positions) : bool{
		if(!$this->settings()->protectBuilding){
			return true;
		}
		$border = $this->getActiveBorder($player, $world);
		if($border === null){
			return true;
		}
		$session = $this->sessions[$player->getId()] ?? null;
		foreach($positions as $position){
			$x = $position->getFloorX();
			$z = $position->getFloorZ();
			if(!$border->containsColumn($x, $z)){
				//no message for clicks on the wall itself: players hit it all the time
				if($session === null || !isset($session->wallBlocks[World::blockHash($x, $position->getFloorY(), $z)])){
					$this->notifyProtection($player, "protection.build");
				}
				return false;
			}
		}
		return true;
	}

	private function notifyProtection(Player $player, string $key) : void{
		$session = $this->getSession($player);
		$tick = $this->plugin->getServer()->getTick();
		if($tick - $session->lastProtectionMessageTick < 40){
			return;
		}
		$session->lastProtectionMessageTick = $tick;
		$message = $this->plugin->getLang()->tr($player, $key);
		if($message !== ""){
			$player->sendMessage($this->settings()->prefix . $message);
		}
	}

	// --- Wall ----------------------------------------------------------------------------------------

	/**
	 * Called when a player clicks or breaks a block. The server answers a failed interaction by resending the real
	 * blocks around it, which would leave a hole in the wall if the player clicked the wall, so it's redrawn there.
	 */
	public function handleBlockInteraction(Player $player, Vector3 $blockPosition) : void{
		$session = $this->sessions[$player->getId()] ?? null;
		if($session === null || count($session->wallBlocks) === 0){
			return;
		}
		$x = $blockPosition->getFloorX();
		$y = $blockPosition->getFloorY();
		$z = $blockPosition->getFloorZ();
		$session->repairPositions[World::blockHash($x, $y, $z)] = new Vector3($x, $y, $z);
		$this->pendingRepairs[$player->getId()] = $player;
	}

	private function updateWall(Player $player, PlayerSession $session, Border $border, World $world, Vector3 $position) : void{
		$session->needsRefresh = false;
		$settings = $this->settings();
		$blocks = $settings->wallStyle->hasBlocks() ? WallRenderer::calculate($border, $world, $position, $settings) : [];
		if(count($blocks) === 0 && count($session->wallBlocks) === 0){
			return;
		}
		WallRenderer::send($player, $session, $world, $blocks, $border->getWallBlock());
	}

	private function repairWall(Player $player) : void{
		$session = $this->sessions[$player->getId()] ?? null;
		if($session === null || !$player->isConnected()){
			return;
		}
		$positions = $session->repairPositions;
		$session->repairPositions = [];
		if(count($session->wallBlocks) === 0 || $session->wallWorld !== $player->getWorld()->getFolderName()){
			return;
		}
		//the server resends the clicked block and the blocks up to 2 away from it
		$blocks = [];
		foreach($session->wallBlocks as $hash => $block){
			foreach($positions as $position){
				if(abs($block->x - $position->x) <= 2 && abs($block->y - $position->y) <= 2 && abs($block->z - $position->z) <= 2){
					$blocks[$hash] = $block;
					break;
				}
			}
		}
		if(count($blocks) > 0){
			WallRenderer::draw($player, $blocks, $session->wallRuntimeId);
		}
	}

	/**
	 * Sends the glowing particles to players near a border. Called every particle interval.
	 */
	public function updateParticles() : void{
		$settings = $this->settings();
		if(!$settings->wallStyle->hasParticles()){
			return;
		}
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			if(!$player->spawned){
				continue;
			}
			$border = $this->getActiveBorder($player, $player->getWorld());
			if($border !== null){
				$particles = ParticleRenderer::calculate($border, $player->getPosition(), $settings);
				if(count($particles) > 0){
					ParticleRenderer::send($player, $particles);
				}
			}
		}
	}

	// --- Periodic checks -----------------------------------------------------------------------------

	/**
	 * Applies the push-backs and wall repairs queued during the previous tick. Called every tick.
	 */
	public function tick() : void{
		if(count($this->pendingKnockbacks) > 0){
			$knockbacks = $this->pendingKnockbacks;
			$this->pendingKnockbacks = [];
			foreach($knockbacks as [$player, $motion]){
				if($player->isConnected() && $player->isAlive()){
					$player->setMotion($motion);
				}
			}
		}
		if(count($this->pendingTeleports) > 0){
			$teleports = $this->pendingTeleports;
			$this->pendingTeleports = [];
			foreach($teleports as $player){
				$this->teleportAwayFromEdge($player);
			}
		}
		if(count($this->pendingRepairs) > 0){
			$repairs = $this->pendingRepairs;
			$this->pendingRepairs = [];
			foreach($repairs as $player){
				$this->repairWall($player);
			}
		}
	}

	private function teleportAwayFromEdge(Player $player) : void{
		if(!$player->isConnected() || !$player->isAlive()){
			return;
		}
		$location = $player->getLocation();
		$border = $this->getActiveBorder($player, $location->getWorld());
		if($border !== null && $border->getDistanceToEdge($location) < $this->settings()->teleportDistance){
			$player->teleport($this->findSafeLocation($border, $location));
		}
	}

	/**
	 * Moves players who are outside their world's border (for example because it shrank) back inside.
	 * In damage mode they are left outside to be hurt instead.
	 */
	public function checkPlayers() : void{
		if($this->settings()->outsideMode === OutsideMode::DAMAGE){
			return;
		}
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
	 * Hurts players who are outside a border in damage mode. Called twice a second.
	 */
	public function damagePlayers() : void{
		$settings = $this->settings();
		if($settings->outsideMode !== OutsideMode::DAMAGE){
			return;
		}
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			if(!$player->spawned || !$player->isAlive()){
				continue;
			}
			$position = $player->getPosition();
			$border = $this->getActiveBorder($player, $position->getWorld());
			if($border === null){
				continue;
			}
			$damage = self::getOutsideDamage(-$border->getDistanceToEdge($position), $settings);
			if($damage > 0){
				$player->attack(new BorderDamageEvent($player, $border, $damage));
			}
		}
	}

	/**
	 * Returns the damage for a player the given number of blocks outside a border, or 0 if they aren't hurt.
	 */
	public static function getOutsideDamage(float $blocksOutside, Settings $settings) : float{
		$beyond = $blocksOutside - $settings->damageBuffer;
		if($blocksOutside <= 0 || $beyond <= 0){
			return 0.0;
		}
		return max($settings->minDamage, $beyond * $settings->damagePerBlock);
	}

	/**
	 * Redraws the wall for every player in the world, and moves players who are now outside the border back inside.
	 */
	public function refreshWorld(string $worldName) : void{
		$world = $this->plugin->getServer()->getWorldManager()->getWorldByName($worldName);
		if($world === null){
			return;
		}
		$outsideMode = $this->settings()->outsideMode;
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
			if(!$border->contains($player->getPosition()) && $player->isAlive() && $outsideMode === OutsideMode::TELEPORT){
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

	// --- Moving players inside -----------------------------------------------------------------------

	/**
	 * Teleports a player who is outside a border back inside it.
	 *
	 * @return bool false if the player was left outside, because a plugin cancelled BorderPushBackEvent or the teleport
	 */
	public function pushInside(Player $player, Border $border) : bool{
		$location = $player->getLocation();
		if(!$this->callPushBackEvent($player, $border, $location)){
			return false;
		}
		if(!$player->teleport($this->findSafeLocation($border, $location))){
			return false;
		}
		$this->notify($player, $border);
		return true;
	}

	/**
	 * Returns a safe spot inside the border near the given location: as close to the player's height as possible, with
	 * solid ground below and nothing harmful (lava, fire, cactus...) where the player stands.
	 */
	public function findSafeLocation(Border $border, Location $location) : Location{
		$world = $location->getWorld();
		[$x, $z] = $border->clampXZ($location->x, $location->z, $this->settings()->teleportDistance);
		$y = $location->y;
		$safeY = $this->findSafeY($world, (int) floor($x), (int) floor($y), (int) floor($z));
		if($safeY !== null && $safeY !== (int) floor($y)){
			$y = $safeY;
		}
		return new Location($x, $y, $z, $world, $location->yaw, $location->pitch);
	}

	/**
	 * Returns a spot to stand on at the centre of the border.
	 */
	public function getCenterLocation(Border $border, World $world) : Location{
		$x = $border->getCenterX();
		$z = $border->getCenterZ();
		$spawnY = $world->getSpawnLocation()->getFloorY();
		$y = null;
		if($world->loadChunk($x >> Chunk::COORD_BIT_SIZE, $z >> Chunk::COORD_BIT_SIZE) !== null){
			//start from the surface
			$highest = $world->getHighestBlockAt($x, $z);
			$y = $this->findSafeY($world, $x, $highest !== null ? $highest + 1 : $spawnY, $z) ?? ($highest !== null ? $highest + 1 : null);
		}
		return new Location($x + 0.5, $y ?? $spawnY, $z + 0.5, $world, 0.0, 0.0);
	}

	/**
	 * Returns the height closest to $startY where a player can safely stand in the given column, or null if there is
	 * none or the terrain isn't generated yet.
	 */
	private function findSafeY(World $world, int $x, int $startY, int $z) : ?int{
		if($world->loadChunk($x >> Chunk::COORD_BIT_SIZE, $z >> Chunk::COORD_BIT_SIZE) === null){
			return null;
		}
		//feet at $y, head at $y + 1 and ground at $y - 1 must all be inside the world
		$minY = $world->getMinY() + 1;
		$maxY = $world->getMaxY() - 2;
		$startY = max($minY, min($maxY, $startY));
		for($offset = 0; $startY - $offset >= $minY || $startY + $offset <= $maxY; ++$offset){
			$down = $startY - $offset;
			if($down >= $minY && $this->canStandAt($world, $x, $down, $z)){
				return $down;
			}
			$up = $startY + $offset;
			if($offset > 0 && $up <= $maxY && $this->canStandAt($world, $x, $up, $z)){
				return $up;
			}
		}
		return null;
	}

	private function canStandAt(World $world, int $x, int $y, int $z) : bool{
		//blocks with entity collision are things like lava, water, fire, cactus and magma
		$ground = $world->getBlockAt($x, $y - 1, $z, addToCache: false);
		if(!$ground->isSolid() || $ground->hasEntityCollision()){
			return false;
		}
		foreach([$y, $y + 1] as $bodyY){
			$block = $world->getBlockAt($x, $bodyY, $z, addToCache: false);
			if($block->isSolid() || $block->hasEntityCollision()){
				return false;
			}
		}
		return true;
	}

	private function getKnockbackMotion(Border $border, Vector3 $attempted) : Vector3{
		$strength = $this->settings()->knockbackStrength;
		$direction = $border->getInwardDirection($attempted->x, $attempted->z);
		return new Vector3($direction->x * $strength, min(0.4, $strength * 0.5), $direction->z * $strength);
	}

	private function callPushBackEvent(Player $player, Border $border, Vector3 $position) : bool{
		$event = new BorderPushBackEvent($player, $border, $position);
		$event->call();
		return !$event->isCancelled();
	}

	// --- Messages ------------------------------------------------------------------------------------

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

		$lang = $this->plugin->getLang();
		$placeholders = Format::placeholders($border, $lang, $player);
		$message = $lang->tr($player, "push-back.message", $placeholders);
		switch($settings->notificationType){
			case NotificationType::TITLE:
				$title = $lang->tr($player, "push-back.title", $placeholders);
				$subtitle = $lang->tr($player, "push-back.subtitle", $placeholders);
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
					$player->sendToastNotification($lang->tr($player, "push-back.title", $placeholders), $message);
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
