<?php

declare(strict_types=1);

namespace Britt\Task;

use Britt\Main;
use pocketmine\scheduler\Task;

/**
 * @internal Runs every tick: advances timed resizes, and periodically moves players back inside borders and saves
 * pending border changes.
 */
final class BorderTickTask extends Task{

	private int $ticks = 0;

	public function __construct(private readonly Main $plugin){}

	public function onRun() : void{
		++$this->ticks;
		$manager = $this->plugin->getBorderManager();
		$settings = $this->plugin->getSettings();

		$manager->tick();
		if($this->ticks % $settings->checkIntervalTicks === 0){
			$this->plugin->getBorderGuard()->checkPlayers();
		}
		if($this->ticks % $settings->autosaveIntervalTicks === 0){
			$manager->saveIfDirty();
		}
	}
}
