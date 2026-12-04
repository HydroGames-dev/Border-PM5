<?php

declare(strict_types=1);

namespace Britt\Task;

use Britt\Main;
use pocketmine\scheduler\Task;

/**
 * @internal Runs every tick: applies queued push-backs and wall repairs, advances timed resizes, schedules and
 * pre-generation, and periodically updates the HUD and particles, hurts or moves players outside borders and saves
 * pending border changes.
 */
final class BorderTickTask extends Task{

	/** Ticks between boss bar / distance updates and border damage (vanilla hurts twice a second too). */
	private const HUD_INTERVAL = 10;

	private int $ticks = 0;

	public function __construct(private readonly Main $plugin){}

	public function onRun() : void{
		++$this->ticks;
		$manager = $this->plugin->getBorderManager();
		$settings = $this->plugin->getSettings();
		$guard = $this->plugin->getBorderGuard();

		$guard->tick();
		$manager->tick();
		$this->plugin->getPregenerator()->tick();
		if($this->ticks % $settings->checkIntervalTicks === 0){
			$guard->checkPlayers();
		}
		if($this->ticks % self::HUD_INTERVAL === 0){
			$guard->damagePlayers();
			$this->plugin->getBorderHud()->update();
		}
		if($this->ticks % $settings->particleIntervalTicks === 0){
			$guard->updateParticles();
		}
		if($this->ticks % $settings->autosaveIntervalTicks === 0){
			$manager->saveIfDirty();
		}
	}
}
