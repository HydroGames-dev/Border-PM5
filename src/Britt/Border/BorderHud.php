<?php

declare(strict_types=1);

namespace Britt\Border;

use Britt\Config\BossBarMode;
use Britt\Config\NotificationType;
use Britt\Main;
use Britt\Util\Format;
use pocketmine\network\mcpe\protocol\BossEventPacket;
use pocketmine\network\mcpe\protocol\types\BossBarColor;
use pocketmine\player\Player;
use function abs;
use function max;
use function min;

/**
 * @internal Shows the border's boss bar (size and countdowns) and the distance warning near the edge.
 */
final class BorderHud{

	/**
	 * Boss bars currently shown, by player ID.
	 * @phpstan-var array<int, array{id: int, world: string, title: string, percent: float}>
	 */
	private array $bars = [];

	public function __construct(private readonly Main $plugin){}

	/**
	 * Updates the boss bar and distance warning of every player. Called twice a second.
	 */
	public function update() : void{
		$settings = $this->plugin->getSettings();
		$manager = $this->plugin->getBorderManager();
		$guard = $this->plugin->getBorderGuard();
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			if(!$player->spawned){
				continue;
			}
			$world = $player->getWorld();
			$border = $manager->getBorder($world);
			if($border !== null && !$border->isEnabled()){
				$border = null;
			}

			if($settings->bossBarEnabled && $border !== null && ($settings->bossBarMode === BossBarMode::ALWAYS || $border->isActive())){
				[$title, $percent] = $this->getBossBar($player, $border);
				$this->showBossBar($player, $world->getFolderName(), $title, $percent);
			}else{
				$this->hideBossBar($player);
			}

			if($settings->distanceWarningEnabled && $border !== null && $guard->getActiveBorder($player, $world) !== null){
				$distance = $border->getDistanceToEdge($player->getPosition());
				if($distance <= $settings->distanceWarningDistance){
					$lang = $this->plugin->getLang();
					$message = $distance >= 0 ?
						$lang->tr($player, "hud.distance", ["distance" => Format::number(max(0.0, $distance))]) :
						$lang->tr($player, "hud.outside", ["distance" => Format::number(abs($distance))]);
					if($message !== ""){
						match($settings->distanceWarningType){
							NotificationType::TIP => $player->sendTip($message),
							NotificationType::POPUP => $player->sendPopup($message),
							default => $player->sendActionBarMessage($message)
						};
					}
				}
			}
		}
	}

	/**
	 * @return array{string, float} the title and how full the bar is (0 - 1)
	 */
	private function getBossBar(Player $player, Border $border) : array{
		$lang = $this->plugin->getLang();
		$params = Format::placeholders($border, $lang, $player);
		if($border->isResizing()){
			$duration = $border->getResizeDurationTicks();
			return [
				$lang->tr($player, "hud.bossbar.resizing", $params),
				$duration > 0 ? $border->getResizeTicksRemaining() / $duration : 0.0
			];
		}
		$wait = $border->getTicksUntilNextStep();
		$step = $border->getNextScheduleStep();
		if($wait !== null && $step !== null){
			$params["target_size"] = Format::sizeOf($border->getShape(), $step->radius, $lang, $player);
			$params["target"] = Format::number($step->radius, 0);
			$params["time"] = Format::ticks($wait);
			return [
				$lang->tr($player, "hud.bossbar.waiting", $params),
				$step->waitTicks > 0 ? min(1.0, $wait / $step->waitTicks) : 0.0
			];
		}
		return [$lang->tr($player, "hud.bossbar.idle", $params), 1.0];
	}

	private function showBossBar(Player $player, string $worldName, string $title, float $percent) : void{
		$network = $player->getNetworkSession();
		$bar = $this->bars[$player->getId()] ?? null;
		if($bar !== null && $bar["world"] !== $worldName){
			//shown again after a world change, which can make the client forget it
			$network->sendDataPacket(BossEventPacket::hide($bar["id"]));
			$bar = null;
		}
		if($bar === null){
			//the client only shows boss bars of entities it knows, so the bar is attached to the player themself
			$id = $player->getId();
			//the colour is passed by name: its type differs between protocol versions
			$network->sendDataPacket(BossEventPacket::show($id, $title, $percent, color: self::getColor($this->plugin->getSettings()->bossBarColor)));
			$this->bars[$player->getId()] = ["id" => $id, "world" => $worldName, "title" => $title, "percent" => $percent];
			return;
		}
		if($bar["title"] !== $title){
			$network->sendDataPacket(BossEventPacket::title($bar["id"], $title));
			$bar["title"] = $title;
		}
		if(abs($bar["percent"] - $percent) >= 0.001){
			$network->sendDataPacket(BossEventPacket::healthPercent($bar["id"], $percent));
			$bar["percent"] = $percent;
		}
		$this->bars[$player->getId()] = $bar;
	}

	public function hideBossBar(Player $player) : void{
		$bar = $this->bars[$player->getId()] ?? null;
		if($bar !== null){
			unset($this->bars[$player->getId()]);
			if($player->isConnected()){
				$player->getNetworkSession()->sendDataPacket(BossEventPacket::hide($bar["id"]));
			}
		}
	}

	public function removePlayer(Player $player) : void{
		unset($this->bars[$player->getId()]);
	}

	public function hideAll() : void{
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			$this->hideBossBar($player);
		}
		$this->bars = [];
	}

	/**
	 * No native return type: BossBarColor is an enum in newer protocol versions and a class of int constants in older ones.
	 *
	 * @return BossBarColor
	 */
	private static function getColor(string $name){
		return match($name){
			"pink" => BossBarColor::PINK,
			"blue" => BossBarColor::BLUE,
			"green" => BossBarColor::GREEN,
			"yellow" => BossBarColor::YELLOW,
			"purple" => BossBarColor::PURPLE,
			"white" => BossBarColor::WHITE,
			default => BossBarColor::RED
		};
	}
}
