<?php

declare(strict_types=1);

namespace Britt\Pregen;

use Britt\Border\Border;
use Britt\Main;
use Britt\Util\Format;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\World;
use function floor;
use function max;
use function microtime;
use function round;

/**
 * Generates the land inside borders ahead of time, a few chunks at a time, so players don't wait for (and the server
 * doesn't lag on) terrain generation while they explore.
 */
final class Pregenerator{

	/** Refuse areas bigger than this (about a 16,000 x 16,000 block square). */
	public const MAX_CHUNKS = 1_000_000;
	/** Seconds between progress messages. */
	private const REPORT_INTERVAL = 10.0;
	/** Generated chunks kept loaded (they are the neighbours of the next ones), before they are saved and unloaded. */
	private const KEEP_LOADED = 512;

	/**
	 * @var PregenJob[]
	 * @phpstan-var array<string, PregenJob>
	 */
	private array $jobs = [];

	public function __construct(private readonly Main $plugin){}

	public function getJob(string $worldName) : ?PregenJob{
		return $this->jobs[$worldName] ?? null;
	}

	/**
	 * Starts pre-generating the land inside the border, plus the margin from config.yml.
	 *
	 * @throws \InvalidArgumentException if the area is too big
	 * @throws \LogicException if the world is already being pre-generated
	 */
	public function start(Border $border, World $world, ?CommandSender $starter) : PregenJob{
		$worldName = $world->getFolderName();
		if(isset($this->jobs[$worldName])){
			throw new \LogicException("$worldName is already being pre-generated");
		}
		$margin = $this->plugin->getSettings()->pregenMargin;
		if(PregenArea::getBoxSize($border, $margin) > self::MAX_CHUNKS * 2){
			throw new \InvalidArgumentException("The area has more than " . self::MAX_CHUNKS . " chunks");
		}
		$area = PregenArea::fromBorder($border, $margin);
		if($area->getTotal() > self::MAX_CHUNKS){
			throw new \InvalidArgumentException("The area has more than " . self::MAX_CHUNKS . " chunks");
		}
		if(!$world->getAutoSave()){
			$this->plugin->getLogger()->warning("Auto-save is off in \"$worldName\", so pre-generated chunks are only saved when the world is saved.");
		}
		return $this->jobs[$worldName] = new PregenJob($world, $area->getTotal(), $area->getChunks(), $starter);
	}

	/**
	 * Returns how many chunks pre-generating the border would generate.
	 */
	public function countChunks(Border $border) : int{
		$margin = $this->plugin->getSettings()->pregenMargin;
		$box = PregenArea::getBoxSize($border, $margin);
		return $box > self::MAX_CHUNKS * 2 ? $box : PregenArea::fromBorder($border, $margin)->getTotal();
	}

	public function stop(string $worldName) : ?PregenJob{
		$job = $this->jobs[$worldName] ?? null;
		if($job !== null){
			$job->stopped = true;
			unset($this->jobs[$worldName]);
		}
		return $job;
	}

	public function stopAll() : void{
		foreach($this->jobs as $job){
			$job->stopped = true;
		}
		$this->jobs = [];
	}

	/**
	 * Requests more chunks and reports progress. Called every tick.
	 */
	public function tick() : void{
		if($this->jobs === []){
			return;
		}
		$chunksAtOnce = $this->plugin->getSettings()->pregenChunksAtOnce;
		foreach($this->jobs as $worldName => $job){
			if(!$job->world->isLoaded()){
				$this->stop($worldName);
				$this->report($job, "pregen.stopped");
				continue;
			}
			//already generated chunks complete at once, so also limit how many are looked at per tick
			$budget = $chunksAtOnce * 4;
			while($job->inFlight < $chunksAtOnce && $budget-- > 0 && $job->chunks->valid()){
				[$chunkX, $chunkZ] = $job->chunks->current();
				$job->chunks->next();
				$this->request($job, $chunkX, $chunkZ);
			}

			if($job->isFinished()){
				unset($this->jobs[$worldName]);
				$this->unloadRecent($job, 0);
				$this->report($job, "pregen.finished");
			}elseif(microtime(true) - $job->lastReportTime >= self::REPORT_INTERVAL){
				$this->report($job, "pregen.progress");
			}
		}
	}

	private function request(PregenJob $job, int $chunkX, int $chunkZ) : void{
		++$job->inFlight;
		$job->world->requestChunkPopulation($chunkX, $chunkZ, null)->onCompletion(
			function() use ($job, $chunkX, $chunkZ) : void{
				--$job->inFlight;
				++$job->done;
				if(!$job->stopped){
					$job->recent->enqueue(World::chunkHash($chunkX, $chunkZ));
					$this->unloadRecent($job, self::KEEP_LOADED);
				}
			},
			function() use ($job) : void{
				//cancelled, for example because the world is unloading
				--$job->inFlight;
				++$job->failed;
			}
		);
	}

	/**
	 * Saves and unloads the oldest generated chunks until at most $keep are left, unless players (or the generator)
	 * are still using them.
	 */
	private function unloadRecent(PregenJob $job, int $keep) : void{
		$world = $job->world;
		if(!$world->isLoaded()){
			return;
		}
		while($job->recent->count() > $keep){
			World::getXZ($job->recent->dequeue(), $chunkX, $chunkZ);
			$world->unloadChunk($chunkX, $chunkZ);
		}
	}

	private function report(PregenJob $job, string $key) : void{
		$now = microtime(true);
		$elapsed = $now - $job->lastReportTime;
		$rate = $elapsed > 0 ? ($job->done - $job->lastReportDone) / $elapsed : 0.0;
		$job->lastReportTime = $now;
		$job->lastReportDone = $job->done;
		$remaining = $job->total - $job->done - $job->failed;

		$lang = $this->plugin->getLang();
		$params = fn(?CommandSender $recipient) : array => [
			"world" => $job->world->getFolderName(),
			"percent" => self::getPercent($job),
			"done" => Format::number($job->done, 0),
			"total" => Format::number($job->total, 0),
			"rate" => Format::number(round($rate, 1)),
			"time" => Format::duration($key === "pregen.finished" ?
				(int) round($now - $job->startTime) :
				($rate > 0 ? (int) round($remaining / $rate) : 0)
			),
		];
		$this->plugin->getLogger()->info($lang->tr(null, $key, $params(null)));
		$starter = $job->starter;
		if($starter instanceof Player && $starter->isConnected()){
			$starter->sendMessage($this->plugin->getSettings()->prefix . $lang->tr($starter, $key, $params($starter)));
		}
	}

	/**
	 * Called when a world is unloaded.
	 */
	public function onWorldUnload(World $world) : void{
		$job = $this->stop($world->getFolderName());
		if($job !== null){
			$this->report($job, "pregen.stopped");
		}
	}

	public static function getPercent(PregenJob $job) : string{
		return Format::number(max(0.0, floor($job->getProgress() * 1000) / 10));
	}
}
