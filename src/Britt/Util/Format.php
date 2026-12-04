<?php

declare(strict_types=1);

namespace Britt\Util;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Lang\Lang;
use pocketmine\block\utils\Colored;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use function ceil;
use function count;
use function intdiv;
use function max;
use function number_format;

final class Format{

	private function __construct(){
		//NOOP
	}

	/**
	 * Formats a number of seconds as e.g. "45s", "2m 30s" or "1h 5m".
	 */
	public static function duration(int $seconds) : string{
		$seconds = max(0, $seconds);
		if($seconds < 60){
			return $seconds . "s";
		}
		$hours = intdiv($seconds, 3600);
		$minutes = intdiv($seconds % 3600, 60);
		$seconds %= 60;
		if($hours > 0){
			return $hours . "h" . ($minutes > 0 ? " " . $minutes . "m" : "");
		}
		return $minutes . "m" . ($seconds > 0 ? " " . $seconds . "s" : "");
	}

	/**
	 * Formats a number of seconds without spaces and without losing precision, e.g. "90s" as "1m30s" or "1h5m30s".
	 * Parse::duration() reads it back.
	 */
	public static function compactDuration(int $seconds) : string{
		if($seconds <= 0){
			return "0s";
		}
		$hours = intdiv($seconds, 3600);
		$minutes = intdiv($seconds % 3600, 60);
		$seconds %= 60;
		return ($hours > 0 ? $hours . "h" : "") . ($minutes > 0 ? $minutes . "m" : "") . ($seconds > 0 ? $seconds . "s" : "");
	}

	/**
	 * Formats ticks as a duration, rounding up so a countdown never shows "0s" before it ends.
	 */
	public static function ticks(int $ticks) : string{
		return self::duration((int) ceil(max(0, $ticks) / 20));
	}

	public static function number(float|int $number, int $decimals = 1) : string{
		return number_format($number, $decimals, ".", ",");
	}

	/**
	 * Formats the size of a border with the given shape and radius, e.g. "101 x 101" or "101 across (round)".
	 */
	public static function sizeOf(BorderShape $shape, int $radius, Lang $lang, ?CommandSender $recipient) : string{
		return $lang->tr($recipient, $shape === BorderShape::CIRCLE ? "size.circle" : "size.square", [
			"width" => self::number($radius * 2 + 1, 0)
		]);
	}

	public static function size(Border $border, Lang $lang, ?CommandSender $recipient) : string{
		return self::sizeOf($border->getShape(), $border->getRadius(), $lang, $recipient);
	}

	/**
	 * The size the border is resizing to, or its current size if it isn't resizing.
	 */
	public static function targetSize(Border $border, Lang $lang, ?CommandSender $recipient) : string{
		return self::sizeOf($border->getShape(), $border->getTargetRadius(), $lang, $recipient);
	}

	public static function shape(BorderShape $shape, Lang $lang, ?CommandSender $recipient) : string{
		return $lang->tr($recipient, $shape === BorderShape::CIRCLE ? "shape.circle" : "shape.square");
	}

	/**
	 * Placeholders for border messages: {world} {radius} {size} {width} {target} {target_size} {target_width} {time}.
	 *
	 * @return string[]
	 * @phpstan-return array<string, string>
	 */
	public static function placeholders(Border $border, Lang $lang, ?CommandSender $recipient) : array{
		return [
			"world" => $border->getWorldName(),
			"radius" => self::number($border->getRadius(), 0),
			"size" => self::size($border, $lang, $recipient),
			"width" => self::number($border->getSize(), 0),
			"target" => self::number($border->getTargetRadius(), 0),
			"target_size" => self::targetSize($border, $lang, $recipient),
			"target_width" => self::number($border->getTargetRadius() * 2 + 1, 0),
			"time" => self::ticks($border->getResizeTicksRemaining()),
		];
	}

	/**
	 * Returns the wall block's display name, e.g. "Red Stained Glass".
	 */
	public static function wallBlock(Border $border) : string{
		$block = $border->getWallBlock();
		return ($block instanceof Colored ? $block->getColor()->getDisplayName() . " " : "") . $block->getName();
	}

	/**
	 * Human-readable details of a border, one line per entry.
	 *
	 * @param CommandSender|null $viewer if a player in the border's world, the distance to the edge is included
	 *
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public static function describe(Border $border, Lang $lang, ?CommandSender $viewer = null) : array{
		$world = $border->getWorld();
		$params = self::placeholders($border, $lang, $viewer);
		$lines = [
			$lang->tr($viewer, $world === null ? "info.not-loaded" : "info.world", $params),
			$lang->tr($viewer, "info.status", ["status" => $lang->tr($viewer, $border->isEnabled() ? "status.enabled" : "status.disabled")]),
			$lang->tr($viewer, "info.size", $params),
			$lang->tr($viewer, "info.shape", ["shape" => self::shape($border->getShape(), $lang, $viewer)]),
			$lang->tr($viewer, "info.center", ["x" => $border->getCenterX(), "z" => $border->getCenterZ()]),
			$lang->tr($viewer, "info.area", [
				"min_x" => $border->getMinX(), "max_x" => $border->getMaxX(),
				"min_z" => $border->getMinZ(), "max_z" => $border->getMaxZ()
			]),
			$lang->tr($viewer, "info.wall", ["block" => self::wallBlock($border)]),
		];
		if($border->isResizing()){
			$lines[] = $lang->tr($viewer, "info.resizing", $params);
		}
		$schedule = self::scheduleStatus($border, $lang, $viewer);
		if($schedule !== null){
			$lines[] = $schedule;
		}
		if($viewer instanceof Player && $world !== null && $viewer->getWorld() === $world){
			$distance = $border->getDistanceToEdge($viewer->getPosition());
			$lines[] = $distance >= 0 ?
				$lang->tr($viewer, "info.inside", ["distance" => self::number($distance)]) :
				$lang->tr($viewer, "info.outside", ["distance" => self::number(-$distance)]);
		}
		return $lines;
	}

	/**
	 * Returns a line about the border's shrink schedule, or null if it has none.
	 */
	public static function scheduleStatus(Border $border, Lang $lang, ?CommandSender $recipient) : ?string{
		$steps = count($border->getSchedule());
		if($steps === 0){
			return null;
		}
		if(!$border->isScheduleRunning()){
			return $lang->tr($recipient, "info.schedule-steps", ["steps" => $steps]);
		}
		$wait = $border->getTicksUntilNextStep();
		$number = $border->getScheduleStepsStarted() + 1;
		if($wait !== null){
			return $lang->tr($recipient, "info.schedule-waiting", ["number" => $number, "steps" => $steps, "time" => self::ticks($wait)]);
		}
		if($border->getNextScheduleStep() === null){
			return $lang->tr($recipient, "info.schedule-ending");
		}
		return $lang->tr($recipient, "info.schedule-resizing", ["number" => $number - 1, "steps" => $steps]);
	}
}
