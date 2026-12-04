<?php

declare(strict_types=1);

namespace Britt\Task;

use Britt\Main;
use pocketmine\scheduler\Task;

/**
 * @internal Runs every tick: applies queued push-backs and wall repairs, advances timed resizes, and periodically moves
 * players back inside borders and saves pending border changes.
 */
final class BorderTickTask extends Task{

	private int $ticks = 0;

	public function __construct(private readonly Main $plugin){}

	public function onRun() : void{
		++$this->ticks;
		$manager = $this->plugin->getBorderManager();
		$settings = $this->plugin->getSettings();

		$guard = $this->plugin->getBorderGuard();

		$guard->tick();
		$manager->tick();
		if($this->ticks % $settings->checkIntervalTicks === 0){
			$guard->checkPlayers();
		}
		if($this->ticks % $settings->autosaveIntervalTicks === 0){
			$manager->saveIfDirty();
		}
	}
}
