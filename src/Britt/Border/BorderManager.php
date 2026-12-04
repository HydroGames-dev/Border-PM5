<?php

declare(strict_types=1);

namespace Britt\Border;

use Britt\Event\BorderChangeEvent;
use Britt\Event\BorderChangeType;
use Britt\Main;
use Britt\Util\Format;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\utils\ConfigLoadException;
use pocketmine\utils\Filesystem;
use pocketmine\world\Position;
use pocketmine\world\World;
use function count;
use function file_exists;
use function in_array;
use function hash_file;
use function is_array;
use function ksort;
use function yaml_emit;
use const YAML_UTF8_ENCODING;

/**
 * Keeps track of every border (at most one per world) and saves them to borders.yml.
 *
 * Get it with `Main::getInstance()->getBorderManager()`.
 */
final class BorderManager{

	/**
	 * @var Border[]
	 * @phpstan-var array<int|string, Border>
	 */
	private array $borders = [];
	/**
	 * State of each border at its last change, used to announce resizes and schedule steps.
	 * @phpstan-var array<int|string, array{resizing: bool, schedule: bool, radius: int}>
	 */
	private array $states = [];
	/**
	 * Worlds whose border is resizing or running a schedule, and so must be ticked.
	 * @var true[]
	 * @phpstan-var array<int|string, true>
	 */
	private array $active = [];
	private bool $dirty = false;
	/** Hash of borders.yml when it was last loaded or saved, to notice when it is edited by hand. */
	private ?string $fileHash = null;

	public function __construct(
		private readonly Main $plugin,
		private readonly string $filePath
	){}

	/**
	 * Loads all borders from borders.yml, replacing the ones currently loaded.
	 *
	 * @return bool whether borders.yml existed
	 * @throws ConfigLoadException if borders.yml isn't valid YAML, in which case the current borders are kept
	 */
	public function load() : bool{
		//read the file first, so a broken file doesn't remove the current borders
		$entries = file_exists($this->filePath) ? (new Config($this->filePath, Config::YAML))->getAll() : null;

		foreach($this->borders as $border){
			$border->setChangeListener(null);
		}
		$this->borders = [];
		$this->states = [];
		$this->active = [];
		$this->dirty = false;
		$this->fileHash = $this->hashFile();

		if($entries === null){
			return false;
		}
		$logger = $this->plugin->getLogger();
		foreach($entries as $worldName => $data){
			$worldName = (string) $worldName;
			if(!is_array($data)){
				$logger->warning("borders.yml: skipped \"$worldName\" because it is not a list of border settings.");
				continue;
			}
			try{
				$border = Border::fromArray($worldName, $data);
			}catch(\InvalidArgumentException $e){
				$logger->warning("borders.yml: skipped the border of \"$worldName\": " . $e->getMessage());
				continue;
			}
			try{
				WallBlockParser::parse($border->getWallBlockName(), $border->getWallColor());
			}catch(\InvalidArgumentException $e){
				$logger->warning("borders.yml: the wall block of \"$worldName\" is invalid (" . $e->getMessage() . "). Red stained glass will be shown instead.");
			}
			$this->track($border);
		}
		return true;
	}

	public function save() : void{
		$data = [];
		foreach($this->borders as $worldName => $border){
			$data[$worldName] = $border->toArray();
		}
		ksort($data);
		//written directly rather than through Config, which would read (and choke on) a broken file first
		Filesystem::safeFilePutContents($this->filePath, yaml_emit($data, YAML_UTF8_ENCODING));
		$this->dirty = false;
		$this->fileHash = $this->hashFile();
	}

	/**
	 * Reloads borders.yml. Changes that haven't been saved yet (such as the progress of a timed resize) are kept,
	 * unless borders.yml was edited since it was last saved: then the file wins.
	 *
	 * @throws ConfigLoadException if borders.yml isn't valid YAML, in which case the current borders are kept
	 */
	public function reload() : void{
		if($this->dirty){
			if($this->hashFile() === $this->fileHash){
				$this->save();
			}else{
				$this->plugin->getLogger()->notice("borders.yml was edited, so border changes made since it was last saved were replaced by the file.");
			}
		}
		$this->load();
	}

	private function hashFile() : ?string{
		if(!file_exists($this->filePath)){
			return null;
		}
		$hash = hash_file("sha256", $this->filePath);
		return $hash !== false ? $hash : null;
	}

	public function saveIfDirty() : void{
		if($this->dirty){
			$this->save();
		}
	}

	public function isDirty() : bool{
		return $this->dirty;
	}

	public function getBorder(World|string $world) : ?Border{
		return $this->borders[$world instanceof World ? $world->getFolderName() : $world] ?? null;
	}

	public function hasBorder(World|string $world) : bool{
		return $this->getBorder($world) !== null;
	}

	/**
	 * Returns every border, keyed by world folder name. Note that PHP turns numeric names (like "123") into integer
	 * keys, so use Border::getWorldName() rather than the key where a string is needed.
	 *
	 * @return Border[]
	 * @phpstan-return array<int|string, Border>
	 */
	public function getBorders() : array{
		return $this->borders;
	}

	/**
	 * Returns whether a position is allowed by the borders: true if its world has no enabled border or it is inside it.
	 */
	public function isInsideBorder(Position $position) : bool{
		$border = $this->getBorder($position->getWorld());
		return $border === null || !$border->isEnabled() || $border->contains($position);
	}

	/**
	 * Creates a border for a world. Values left as null use the defaults from config.yml, and the centre defaults
	 * to the world's spawn point (or X=0 Z=0 if the world isn't loaded).
	 *
	 * @throws \InvalidArgumentException if the world already has a border, or a value is out of range
	 */
	public function createBorder(World|string $world, ?int $radius = null, ?int $centerX = null, ?int $centerZ = null, ?BorderShape $shape = null) : Border{
		$worldName = $world instanceof World ? $world->getFolderName() : $world;
		if($centerX === null || $centerZ === null){
			$spawn = ($world instanceof World ? $world : $this->plugin->getServer()->getWorldManager()->getWorldByName($worldName))?->getSpawnLocation();
			$centerX ??= $spawn !== null ? $spawn->getFloorX() : 0;
			$centerZ ??= $spawn !== null ? $spawn->getFloorZ() : 0;
		}
		$settings = $this->plugin->getSettings();
		$border = new Border(
			$worldName,
			$centerX,
			$centerZ,
			$radius ?? $settings->defaultRadius,
			true,
			$settings->defaultWallBlock,
			$settings->defaultWallColor
		);
		$border->setShape($shape ?? $settings->defaultShape);
		$this->addBorder($border);
		return $border;
	}

	/**
	 * @throws \InvalidArgumentException if the world already has a border
	 */
	public function addBorder(Border $border) : void{
		if(isset($this->borders[$border->getWorldName()])){
			throw new \InvalidArgumentException("World \"" . $border->getWorldName() . "\" already has a border");
		}
		$this->track($border);
		$this->dirty = true;
		(new BorderChangeEvent($border, BorderChangeType::CREATED))->call();
	}

	public function removeBorder(World|string $world) : bool{
		$border = $this->getBorder($world);
		if($border === null){
			return false;
		}
		$border->setChangeListener(null);
		unset($this->borders[$border->getWorldName()], $this->states[$border->getWorldName()], $this->active[$border->getWorldName()]);
		$this->dirty = true;
		(new BorderChangeEvent($border, BorderChangeType::REMOVED))->call();
		return true;
	}

	/**
	 * @internal Advances timed resizes and shrink schedules. Called every server tick.
	 */
	public function tick() : void{
		if(count($this->active) === 0){
			return;
		}
		$warnings = $this->plugin->getSettings()->scheduleWarnings;
		foreach($this->active as $worldName => $_){
			//a BorderChangeEvent listener may have removed the border during this loop
			$border = $this->borders[$worldName] ?? null;
			if($border === null){
				continue;
			}
			$border->tick();
			//the countdown of a schedule changes every tick without a BorderChangeEvent: save it with the autosave
			$this->dirty = true;

			$ticks = $border->getTicksUntilNextStep();
			if($ticks !== null && $ticks > 0 && $ticks % 20 === 0 && in_array($ticks / 20, $warnings, true)){
				$step = $border->getNextScheduleStep();
				if($step !== null){
					$this->announce($border, "schedule.warning", function(?Player $player) use ($border, $step, $ticks) : array{
						return $this->getStepPlaceholders($border, $step, $ticks, $player);
					});
				}
			}
		}
	}

	private function track(Border $border) : void{
		$worldName = $border->getWorldName();
		$this->borders[$worldName] = $border;
		$this->states[$worldName] = self::getState($border);
		if($border->isActive()){
			$this->active[$worldName] = true;
		}
		$border->setChangeListener(fn(Border $border) => $this->onBorderChange($border));
	}

	/**
	 * @phpstan-return array{resizing: bool, schedule: bool, radius: int}
	 */
	private static function getState(Border $border) : array{
		return [
			"resizing" => $border->isResizing(),
			"schedule" => $border->isScheduleRunning(),
			"radius" => $border->getRadius()
		];
	}

	private function onBorderChange(Border $border) : void{
		$this->dirty = true;
		$worldName = $border->getWorldName();
		$old = $this->states[$worldName] ?? self::getState($border);
		$new = self::getState($border);
		$this->states[$worldName] = $new;
		if($border->isActive()){
			$this->active[$worldName] = true;
		}else{
			unset($this->active[$worldName]);
		}

		(new BorderChangeEvent($border, BorderChangeType::UPDATED))->call();

		$placeholders = fn(?Player $player) : array => Format::placeholders($border, $this->plugin->getLang(), $player);
		if(!$old["schedule"] && $new["schedule"]){
			$step = $border->getNextScheduleStep();
			$ticks = $border->getTicksUntilNextStep();
			if($step !== null && $ticks !== null){
				$this->announce($border, "schedule.started", fn(?Player $player) : array => $this->getStepPlaceholders($border, $step, $ticks, $player));
			}
		}

		if(!$old["resizing"] && $new["resizing"]){
			$this->announce($border, "resize.started", $placeholders);
		}elseif(
			!$new["resizing"] &&
			//a timed resize ended, or a schedule step changed the size at once
			($old["resizing"] || ($old["schedule"] && $old["radius"] !== $new["radius"])) &&
			//the schedule messages below say it instead
			$old["schedule"] === $new["schedule"] &&
			!($new["schedule"] && $border->getNextScheduleStep() === null)
		){
			$this->announce($border, "resize.finished", $placeholders);
		}

		if($old["schedule"] && !$new["schedule"]){
			$this->announce($border, $border->isScheduleFinished() ? "schedule.finished" : "schedule.stopped", $placeholders);
		}
	}

	/**
	 * @return string[]
	 * @phpstan-return array<string, string>
	 */
	private function getStepPlaceholders(Border $border, ScheduleStep $step, int $ticks, ?Player $player) : array{
		$lang = $this->plugin->getLang();
		$params = Format::placeholders($border, $lang, $player);
		$params["target"] = Format::number($step->radius, 0);
		$params["target_size"] = Format::sizeOf($border->getShape(), $step->radius, $lang, $player);
		$params["target_width"] = Format::number($step->radius * 2 + 1, 0);
		$params["time"] = Format::ticks($ticks);
		return $params;
	}

	/**
	 * Sends a message to every player in the border's world, in their language.
	 *
	 * @phpstan-param \Closure(?Player) : array<string, string> $placeholders
	 */
	private function announce(Border $border, string $key, \Closure $placeholders) : void{
		$lang = $this->plugin->getLang();
		if($lang->isOff($key)){
			return;
		}
		$world = $border->getWorld();
		if($world === null){
			return;
		}
		$prefix = $this->plugin->getSettings()->prefix;
		foreach($world->getPlayers() as $player){
			$message = $lang->tr($player, $key, $placeholders($player));
			if($message !== ""){
				$player->sendMessage($prefix . $message);
			}
		}
	}
}
