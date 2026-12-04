<?php

declare(strict_types=1);

namespace Britt\Pregen;

use pocketmine\command\CommandSender;
use pocketmine\world\World;
use function microtime;

/**
 * @internal The progress of pre-generating one world.
 */
final class PregenJob{

	public int $done = 0;
	public int $failed = 0;
	public int $inFlight = 0;
	public bool $stopped = false;
	public readonly float $startTime;
	public float $lastReportTime;
	public int $lastReportDone = 0;
	/**
	 * Chunks generated recently, oldest first, to unload once enough newer ones are done.
	 * @var \SplQueue<int>
	 */
	public \SplQueue $recent;

	/**
	 * @param \Generator<int, array{int, int}, void, void> $chunks
	 */
	public function __construct(
		public readonly World $world,
		public readonly int $total,
		public readonly \Generator $chunks,
		public readonly ?CommandSender $starter
	){
		$this->startTime = $this->lastReportTime = microtime(true);
		/** @var \SplQueue<int> $recent */
		$recent = new \SplQueue();
		$this->recent = $recent;
	}

	public function getProgress() : float{
		return $this->total > 0 ? ($this->done + $this->failed) / $this->total : 1.0;
	}

	public function isFinished() : bool{
		return $this->inFlight === 0 && !$this->chunks->valid();
	}
}
