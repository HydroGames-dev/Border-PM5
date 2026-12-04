<?php

declare(strict_types=1);

namespace Britt\Border;

use pocketmine\block\Block;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Vector3;
use pocketmine\Server;
use pocketmine\world\World;
use Britt\Util\Format;
use Britt\Util\Parse;
use function abs;
use function array_values;
use function count;
use function floor;
use function intdiv;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function max;
use function min;
use function round;
use function sqrt;
use function trim;

/**
 * A square or round border centred on a block column of a world.
 *
 * Square: players may stand in any block column from (centre - radius) to (centre + radius) inclusive on both axes,
 * so the playable area is {@link getSize()} = 2 * radius + 1 blocks wide.
 * Round: a circle with the same width, around the middle of the centre block.
 *
 * Changes made through the setters are picked up automatically: walls are redrawn, players are moved
 * inside, a {@link \Britt\Event\BorderChangeEvent} is fired and the change is saved to borders.yml.
 */
final class Border{

	public const MIN_RADIUS = 1;
	public const MAX_RADIUS = 1_000_000;
	/** Vanilla world coordinate limit. */
	public const MAX_COORDINATE = 30_000_000;

	private int $radius;
	private BorderShape $shape = BorderShape::SQUARE;

	private bool $resizing = false;
	private int $resizeFrom = 0;
	private int $resizeTo = 0;
	private int $resizeDuration = 0;
	private int $resizeElapsed = 0;

	/**
	 * @var ScheduleStep[]
	 * @phpstan-var list<ScheduleStep>
	 */
	private array $schedule = [];
	private bool $scheduleRunning = false;
	/** Index of the next step to start. */
	private int $scheduleStep = 0;
	/** Ticks left before the next step starts (only counted while the border isn't resizing). */
	private int $scheduleWait = 0;
	/** Whether the schedule ran to its end (rather than being stopped). */
	private bool $scheduleFinished = false;

	private ?Block $wallBlock = null;
	/** @phpstan-var (\Closure(Border) : void)|null */
	private ?\Closure $changeListener = null;
	private int $updateDepth = 0;
	private bool $changedDuringUpdate = false;

	/**
	 * @throws \InvalidArgumentException if the radius or centre is out of range
	 */
	public function __construct(
		private readonly string $worldName,
		private int $centerX,
		private int $centerZ,
		int $radius,
		private bool $enabled = true,
		private string $wallBlockName = WallBlockParser::DEFAULT_BLOCK,
		private string $wallColor = WallBlockParser::DEFAULT_COLOR
	){
		self::checkCoordinate($centerX);
		self::checkCoordinate($centerZ);
		$this->radius = self::checkRadius($radius);
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function checkRadius(int $radius) : int{
		if($radius < self::MIN_RADIUS || $radius > self::MAX_RADIUS){
			throw new \InvalidArgumentException("Radius must be between " . self::MIN_RADIUS . " and " . self::MAX_RADIUS . ", got $radius");
		}
		return $radius;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public static function checkCoordinate(int $coordinate) : int{
		if(abs($coordinate) > self::MAX_COORDINATE){
			throw new \InvalidArgumentException("Coordinates must be between -" . self::MAX_COORDINATE . " and " . self::MAX_COORDINATE . ", got $coordinate");
		}
		return $coordinate;
	}

	public function getWorldName() : string{ return $this->worldName; }

	/**
	 * Returns the border's world, or null if it isn't loaded.
	 */
	public function getWorld() : ?World{
		return Server::getInstance()->getWorldManager()->getWorldByName($this->worldName);
	}

	public function getCenterX() : int{ return $this->centerX; }

	public function getCenterZ() : int{ return $this->centerZ; }

	/** Distance in blocks from the centre column to the last playable column on each side. */
	public function getRadius() : int{ return $this->radius; }

	/** Width of the playable area in blocks (2 * radius + 1). */
	public function getSize() : int{ return $this->radius * 2 + 1; }

	public function getShape() : BorderShape{ return $this->shape; }

	public function setShape(BorderShape $shape) : void{
		if($this->shape !== $shape){
			$this->shape = $shape;
			$this->onChange();
		}
	}

	public function isRound() : bool{ return $this->shape === BorderShape::CIRCLE; }

	/** Bounding box of the playable area: the first and last playable block columns (also for round borders). */
	public function getMinX() : int{ return $this->centerX - $this->radius; }

	public function getMaxX() : int{ return $this->centerX + $this->radius; }

	public function getMinZ() : int{ return $this->centerZ - $this->radius; }

	public function getMaxZ() : int{ return $this->centerZ + $this->radius; }

	public function isEnabled() : bool{ return $this->enabled; }

	public function setEnabled(bool $enabled) : void{
		if($this->enabled !== $enabled){
			$this->enabled = $enabled;
			$this->onChange();
		}
	}

	/**
	 * Changes the radius immediately. Stops any running timed resize.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function setRadius(int $radius) : void{
		$radius = self::checkRadius($radius);
		if($this->radius !== $radius || $this->resizing){
			$this->resizing = false;
			$this->radius = $radius;
			$this->onChange();
		}
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function setCenter(int $x, int $z) : void{
		self::checkCoordinate($x);
		self::checkCoordinate($z);
		if($this->centerX !== $x || $this->centerZ !== $z){
			$this->centerX = $x;
			$this->centerZ = $z;
			$this->onChange();
		}
	}

	public function getWallBlockName() : string{ return $this->wallBlockName; }

	public function getWallColor() : string{ return $this->wallColor; }

	/**
	 * @param string $blockName e.g. "stained_glass", "glass", "barrier" or "red_wool"
	 * @param string $color     a dye colour name, or "none" to use the block as-is
	 *
	 * @throws \InvalidArgumentException if the block or colour is not recognised
	 */
	public function setWallBlock(string $blockName, string $color = WallBlockParser::NO_COLOR) : void{
		$blockName = trim($blockName);
		$block = WallBlockParser::parse($blockName, $color);
		$color = WallBlockParser::normalizeColor($color);
		if($this->wallBlockName !== $blockName || $this->wallColor !== $color){
			$this->wallBlockName = $blockName;
			$this->wallColor = $color;
			$this->wallBlock = $block;
			$this->onChange();
		}
	}

	/**
	 * The block shown to players as the border wall. Falls back to red stained glass if the configured block is invalid.
	 * The returned block is shared: do not modify it.
	 */
	public function getWallBlock() : Block{
		if($this->wallBlock === null){
			try{
				$this->wallBlock = WallBlockParser::parse($this->wallBlockName, $this->wallColor);
			}catch(\InvalidArgumentException){
				$this->wallBlock = WallBlockParser::getFallbackBlock();
			}
		}
		return $this->wallBlock;
	}

	/**
	 * Gradually grows or shrinks the border to the given radius over the given number of server ticks (20 ticks = 1 second).
	 * A duration of 0 resizes immediately.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function resizeTo(int $radius, int $durationTicks) : void{
		$radius = self::checkRadius($radius);
		if($durationTicks <= 0 || $radius === $this->radius){
			$this->setRadius($radius);
			return;
		}
		$durationTicks = min($durationTicks, ScheduleStep::MAX_TICKS);
		$this->resizing = true;
		$this->resizeFrom = $this->radius;
		$this->resizeTo = $radius;
		$this->resizeDuration = $durationTicks;
		$this->resizeElapsed = 0;
		$this->onChange();
	}

	public function isResizing() : bool{ return $this->resizing; }

	/** The radius the border is resizing towards, or the current radius if it isn't resizing. */
	public function getTargetRadius() : int{
		return $this->resizing ? $this->resizeTo : $this->radius;
	}

	public function getResizeTicksRemaining() : int{
		return $this->resizing ? max(0, $this->resizeDuration - $this->resizeElapsed) : 0;
	}

	/** Total length of the running timed resize, or 0 if it isn't resizing. */
	public function getResizeDurationTicks() : int{
		return $this->resizing ? $this->resizeDuration : 0;
	}

	/**
	 * Stops a timed resize at the current radius.
	 */
	public function cancelResize() : void{
		if($this->resizing){
			$this->resizing = false;
			$this->onChange();
		}
	}

	/**
	 * Returns the shrink schedule: steps that are started one after another by {@link startSchedule()}.
	 *
	 * @return ScheduleStep[]
	 * @phpstan-return list<ScheduleStep>
	 */
	public function getSchedule() : array{ return $this->schedule; }

	/**
	 * Replaces the shrink schedule. A running schedule carries on with the new steps.
	 *
	 * @param ScheduleStep[] $steps
	 */
	public function setSchedule(array $steps) : void{
		$this->schedule = array_values($steps);
		if($this->scheduleRunning && $this->scheduleStep < count($this->schedule) && $this->scheduleWait <= 0){
			$this->scheduleWait = $this->schedule[$this->scheduleStep]->waitTicks;
		}
		$this->onChange();
	}

	public function addScheduleStep(ScheduleStep $step) : void{
		$steps = $this->schedule;
		$steps[] = $step;
		$this->setSchedule($steps);
	}

	/**
	 * @param int $index 0-based
	 *
	 * @return bool false if there is no such step
	 */
	public function removeScheduleStep(int $index) : bool{
		if(!isset($this->schedule[$index])){
			return false;
		}
		$steps = $this->schedule;
		unset($steps[$index]);
		if($this->scheduleRunning && $index < $this->scheduleStep){
			--$this->scheduleStep; //keep pointing at the same next step
		}
		$this->setSchedule($steps);
		return true;
	}

	/**
	 * Starts the shrink schedule from its first step.
	 *
	 * @throws \LogicException if the schedule has no steps
	 */
	public function startSchedule() : void{
		if(count($this->schedule) === 0){
			throw new \LogicException("The border of $this->worldName has no schedule steps");
		}
		$this->scheduleRunning = true;
		$this->scheduleFinished = false;
		$this->scheduleStep = 0;
		$this->scheduleWait = $this->schedule[0]->waitTicks;
		$this->onChange();
	}

	/**
	 * Stops the shrink schedule. A resize started by it carries on: use {@link cancelResize()} to stop that too.
	 */
	public function stopSchedule() : void{
		if($this->scheduleRunning){
			$this->scheduleRunning = false;
			$this->scheduleFinished = false;
			$this->onChange();
		}
	}

	public function isScheduleRunning() : bool{ return $this->scheduleRunning; }

	/**
	 * Returns whether the last run of the schedule went through every step (true) or was stopped (false).
	 */
	public function isScheduleFinished() : bool{ return $this->scheduleFinished; }

	/** Number of schedule steps that have been started (0 before the first one starts). */
	public function getScheduleStepsStarted() : int{
		return $this->scheduleRunning ? $this->scheduleStep : 0;
	}

	/**
	 * Returns the next step the schedule will start, or null if the schedule isn't running or every step has started.
	 */
	public function getNextScheduleStep() : ?ScheduleStep{
		return $this->scheduleRunning ? $this->schedule[$this->scheduleStep] ?? null : null;
	}

	/**
	 * Returns the ticks until the schedule starts its next step, or null if it isn't counting down
	 * (the schedule isn't running, every step has started, or the border is still resizing).
	 */
	public function getTicksUntilNextStep() : ?int{
		if(!$this->scheduleRunning || $this->resizing || !isset($this->schedule[$this->scheduleStep])){
			return null;
		}
		return max(0, $this->scheduleWait);
	}

	/**
	 * @internal Advances a timed resize or the shrink schedule. Called once per server tick by the plugin.
	 */
	public function tick(int $ticks = 1) : void{
		if($this->resizing){
			$this->tickResize($ticks);
		}elseif($this->scheduleRunning){
			$this->tickSchedule($ticks);
		}
	}

	/**
	 * Returns whether the border changes over time (it is resizing or running a schedule).
	 */
	public function isActive() : bool{
		return $this->resizing || $this->scheduleRunning;
	}

	private function tickSchedule(int $ticks) : void{
		if(!isset($this->schedule[$this->scheduleStep])){
			//every step has started and the last resize has finished
			$this->scheduleRunning = false;
			$this->scheduleFinished = true;
			$this->onChange();
			return;
		}
		$this->scheduleWait -= $ticks;
		if($this->scheduleWait > 0){
			return;
		}
		$step = $this->schedule[$this->scheduleStep++];
		if(isset($this->schedule[$this->scheduleStep])){
			$this->scheduleWait = $this->schedule[$this->scheduleStep]->waitTicks;
		}
		$this->update(function() use ($step) : void{
			$this->resizeTo($step->radius, $step->durationTicks);
			if(!$this->resizing && !isset($this->schedule[$this->scheduleStep])){
				//the last step was immediate
				$this->scheduleRunning = false;
				$this->scheduleFinished = true;
			}
			$this->changedDuringUpdate = true; //a step started, even if the radius didn't change
		});
	}

	private function tickResize(int $ticks) : void{
		$this->resizeElapsed += $ticks;
		if($this->resizeElapsed >= $this->resizeDuration){
			$this->resizing = false;
			$radius = $this->resizeTo;
		}else{
			$progress = $this->resizeElapsed / $this->resizeDuration;
			$radius = (int) round($this->resizeFrom + ($this->resizeTo - $this->resizeFrom) * $progress);
		}
		if($radius !== $this->radius || !$this->resizing){
			$this->radius = $radius;
			$this->onChange();
		}
	}

	/**
	 * Returns whether the position is inside the playable area (the Y coordinate is ignored).
	 */
	public function contains(Vector3 $position) : bool{
		return $this->containsXZ($position->x, $position->z);
	}

	public function containsXZ(float|int $x, float|int $z) : bool{
		if($this->shape === BorderShape::CIRCLE){
			$dx = $x - ($this->centerX + 0.5);
			$dz = $z - ($this->centerZ + 0.5);
			$edge = $this->radius + 0.5;
			return $dx * $dx + $dz * $dz <= $edge * $edge;
		}
		$blockX = (int) floor($x);
		$blockZ = (int) floor($z);
		return
			$blockX >= $this->centerX - $this->radius && $blockX <= $this->centerX + $this->radius &&
			$blockZ >= $this->centerZ - $this->radius && $blockZ <= $this->centerZ + $this->radius;
	}

	/**
	 * Returns whether the block column is playable: for round borders, whether the middle of the column is inside.
	 */
	public function containsColumn(int $blockX, int $blockZ) : bool{
		return $this->containsXZ($blockX + 0.5, $blockZ + 0.5);
	}

	/**
	 * Returns the horizontal distance from the position to the nearest edge of the border:
	 * positive when inside, negative when outside.
	 */
	public function getDistanceToEdge(Vector3 $position) : float{
		return $this->getDistanceToEdgeXZ($position->x, $position->z);
	}

	public function getDistanceToEdgeXZ(float|int $x, float|int $z) : float{
		if($this->shape === BorderShape::CIRCLE){
			$dx = $x - ($this->centerX + 0.5);
			$dz = $z - ($this->centerZ + 0.5);
			return $this->radius + 0.5 - sqrt($dx * $dx + $dz * $dz);
		}
		$lowX = $this->getMinX();
		$highX = $this->getMaxX() + 1;
		$lowZ = $this->getMinZ();
		$highZ = $this->getMaxZ() + 1;
		if($this->containsXZ($x, $z)){
			return (float) min($x - $lowX, $highX - $x, $z - $lowZ, $highZ - $z);
		}
		$dx = max($lowX - $x, 0, $x - $highX);
		$dz = max($lowZ - $z, 0, $z - $highZ);
		return -sqrt($dx * $dx + $dz * $dz);
	}

	/**
	 * Moves the given coordinates inside the border, at least $margin blocks away from the edges where possible.
	 *
	 * @return float[]
	 * @phpstan-return array{float, float}
	 */
	public function clampXZ(float|int $x, float|int $z, float $margin = 0.5) : array{
		if($this->shape === BorderShape::CIRCLE){
			$centerX = $this->centerX + 0.5;
			$centerZ = $this->centerZ + 0.5;
			$maxDistance = $this->radius + 0.5 - max(0.5, $margin);
			$dx = $x - $centerX;
			$dz = $z - $centerZ;
			$distance = sqrt($dx * $dx + $dz * $dz);
			if($maxDistance <= 0){
				return [$centerX, $centerZ];
			}
			if($distance <= $maxDistance){
				return [(float) $x, (float) $z];
			}
			return [$centerX + $dx / $distance * $maxDistance, $centerZ + $dz / $distance * $maxDistance];
		}
		return [
			self::clampAxis((float) $x, $this->getMinX(), $this->getMaxX() + 1, $this->centerX + 0.5, $margin),
			self::clampAxis((float) $z, $this->getMinZ(), $this->getMaxZ() + 1, $this->centerZ + 0.5, $margin)
		];
	}

	private static function clampAxis(float $value, int $low, int $high, float $center, float $margin) : float{
		$margin = max(0.5, $margin);
		$min = $low + $margin;
		$max = $high - $margin;
		if($min > $max){
			return $center;
		}
		return min(max($value, $min), $max);
	}

	/**
	 * Returns a horizontal unit vector pointing from the position back into the border:
	 * perpendicular to the edge(s) crossed, or towards the centre if the position is inside.
	 */
	public function getInwardDirection(float|int $x, float|int $z) : Vector3{
		$dx = 0.0;
		$dz = 0.0;
		if($this->shape === BorderShape::CIRCLE){
			$dx = $this->centerX + 0.5 - $x;
			$dz = $this->centerZ + 0.5 - $z;
		}elseif($x < $this->getMinX()){
			$dx = 1.0;
		}elseif($x >= $this->getMaxX() + 1){
			$dx = -1.0;
		}
		if($z < $this->getMinZ()){
			$dz = 1.0;
		}elseif($z >= $this->getMaxZ() + 1){
			$dz = -1.0;
		}
		if($dx === 0.0 && $dz === 0.0){
			$dx = $this->centerX + 0.5 - $x;
			$dz = $this->centerZ + 0.5 - $z;
		}
		$length = sqrt($dx * $dx + $dz * $dz);
		return $length > 0 ? new Vector3($dx / $length, 0, $dz / $length) : Vector3::zero();
	}

	/**
	 * Returns the playable area as a bounding box (for round borders, the box around the circle).
	 */
	public function getAxisAlignedBB(int $minY = World::Y_MIN, int $maxY = World::Y_MAX) : AxisAlignedBB{
		return new AxisAlignedBB($this->getMinX(), $minY, $this->getMinZ(), $this->getMaxX() + 1, $maxY, $this->getMaxZ() + 1);
	}

	/**
	 * @internal
	 * @phpstan-param (\Closure(Border) : void)|null $listener
	 */
	public function setChangeListener(?\Closure $listener) : void{
		$this->changeListener = $listener;
	}

	/**
	 * Makes several changes at once, so they are applied (and reported with BorderChangeEvent) as a single change.
	 * Without this, players could be pushed around by the in-between states, for example when the centre and radius
	 * are changed together.
	 *
	 * ```php
	 * $border->update(function(Border $border) : void{
	 *     $border->setCenter(200, 0);
	 *     $border->setRadius(50);
	 * });
	 * ```
	 *
	 * @phpstan-param \Closure(Border) : void $changes
	 */
	public function update(\Closure $changes) : void{
		++$this->updateDepth;
		try{
			$changes($this);
		}finally{
			--$this->updateDepth;
			if($this->updateDepth === 0 && $this->changedDuringUpdate){
				$this->changedDuringUpdate = false;
				$this->onChange();
			}
		}
	}

	private function onChange() : void{
		if($this->updateDepth > 0){
			$this->changedDuringUpdate = true;
			return;
		}
		if($this->changeListener !== null){
			($this->changeListener)($this);
		}
	}

	/**
	 * @return mixed[]
	 */
	public function toArray() : array{
		$data = [
			"enabled" => $this->enabled,
			"shape" => $this->shape->value,
			"center-x" => $this->centerX,
			"center-z" => $this->centerZ,
			"radius" => $this->radius,
			"wall-block" => $this->wallBlockName,
			"wall-color" => $this->wallColor,
		];
		if($this->resizing){
			//saved so a timed resize carries on where it left off after a restart
			$data["resize-to"] = $this->resizeTo;
			$data["resize-ticks"] = $this->getResizeTicksRemaining();
		}
		if(count($this->schedule) > 0){
			$data["schedule"] = [];
			foreach($this->schedule as $step){
				$data["schedule"][] = [
					"wait" => Format::compactDuration(intdiv($step->waitTicks, 20)),
					"radius" => $step->radius,
					"time" => Format::compactDuration(intdiv($step->durationTicks, 20)),
				];
			}
		}
		if($this->scheduleRunning){
			$data["schedule-step"] = $this->scheduleStep;
			$data["schedule-wait-ticks"] = max(0, $this->scheduleWait);
		}
		return $data;
	}

	/**
	 * @param mixed[] $data
	 *
	 * @throws \InvalidArgumentException if the data is malformed
	 */
	public static function fromArray(string $worldName, array $data) : self{
		$enabled = $data["enabled"] ?? true;
		$centerX = $data["center-x"] ?? 0;
		$centerZ = $data["center-z"] ?? 0;
		$radius = $data["radius"] ?? null;
		$wallBlock = $data["wall-block"] ?? WallBlockParser::DEFAULT_BLOCK;
		$wallColor = $data["wall-color"] ?? WallBlockParser::NO_COLOR;
		if(!is_bool($enabled)){
			throw new \InvalidArgumentException("\"enabled\" must be true or false");
		}
		if(!is_int($centerX) || !is_int($centerZ)){
			throw new \InvalidArgumentException("\"center-x\" and \"center-z\" must be whole numbers");
		}
		if(!is_int($radius)){
			throw new \InvalidArgumentException("\"radius\" must be a whole number");
		}
		if(!is_string($wallBlock) || !is_string($wallColor)){
			throw new \InvalidArgumentException("\"wall-block\" and \"wall-color\" must be text");
		}
		$border = new self($worldName, $centerX, $centerZ, $radius, $enabled, $wallBlock, WallBlockParser::normalizeColor($wallColor));

		$shapeName = $data["shape"] ?? BorderShape::SQUARE->value;
		$shape = is_string($shapeName) ? BorderShape::fromName($shapeName) : null;
		if($shape === null){
			throw new \InvalidArgumentException("\"shape\" must be square or circle");
		}
		$border->shape = $shape;

		$schedule = $data["schedule"] ?? [];
		if(!is_array($schedule)){
			throw new \InvalidArgumentException("\"schedule\" must be a list of steps");
		}
		foreach($schedule as $number => $step){
			$border->schedule[] = self::parseScheduleStep($step, (int) $number + 1);
		}
		$scheduleStep = $data["schedule-step"] ?? null;
		$scheduleWait = $data["schedule-wait-ticks"] ?? null;
		if($scheduleStep !== null || $scheduleWait !== null){
			if(!is_int($scheduleStep) || !is_int($scheduleWait) || $scheduleStep < 0 || $scheduleStep > count($border->schedule)){
				throw new \InvalidArgumentException("\"schedule-step\" and \"schedule-wait-ticks\" are invalid");
			}
			$border->scheduleRunning = true;
			$border->scheduleStep = $scheduleStep;
			$border->scheduleWait = $scheduleWait;
		}

		$resizeTo = $data["resize-to"] ?? null;
		$resizeTicks = $data["resize-ticks"] ?? null;
		if($resizeTo !== null || $resizeTicks !== null){
			if(!is_int($resizeTo) || !is_int($resizeTicks)){
				throw new \InvalidArgumentException("\"resize-to\" and \"resize-ticks\" must be whole numbers");
			}
			$border->resizeTo($resizeTo, $resizeTicks);
		}
		return $border;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	private static function parseScheduleStep(mixed $data, int $number) : ScheduleStep{
		if(!is_array($data)){
			throw new \InvalidArgumentException("schedule step $number must have wait, radius and time");
		}
		$radius = $data["radius"] ?? null;
		$wait = self::parseSeconds($data["wait"] ?? 0);
		$time = self::parseSeconds($data["time"] ?? 0);
		if(!is_int($radius) || $wait === null || $time === null){
			throw new \InvalidArgumentException("schedule step $number needs a whole number radius and times like 90s, 5m or 1h30m");
		}
		try{
			return new ScheduleStep($wait * 20, $radius, $time * 20);
		}catch(\InvalidArgumentException $e){
			throw new \InvalidArgumentException("schedule step $number: " . $e->getMessage(), 0, $e);
		}
	}

	private static function parseSeconds(mixed $value) : ?int{
		return match(true){
			is_int($value) => $value,
			is_string($value) => Parse::duration($value),
			default => null
		};
	}
}
