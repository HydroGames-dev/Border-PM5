<?php

declare(strict_types=1);

namespace Britt\Util;

use Britt\Border\Border;
use pocketmine\block\utils\Colored;
use pocketmine\utils\TextFormat as TF;
use pocketmine\world\Position;
use function intdiv;
use function number_format;
use function round;

final class Format{

	private function __construct(){
		//NOOP
	}

	/**
	 * Formats a number of seconds as e.g. "45s", "2m 30s" or "1h 5m".
	 */
	public static function duration(int $seconds) : string{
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

	public static function ticks(int $ticks) : string{
		return self::duration((int) round($ticks / 20));
	}

	public static function number(float|int $number, int $decimals = 1) : string{
		return number_format($number, $decimals, ".", ",");
	}

	public static function size(Border $border) : string{
		$size = self::number($border->getSize(), 0);
		return "$size x $size";
	}

	/**
	 * The size the border is resizing to, or its current size if it isn't resizing.
	 */
	public static function targetSize(Border $border) : string{
		$size = self::number($border->getTargetRadius() * 2 + 1, 0);
		return "$size x $size";
	}

	/**
	 * Placeholders for the configurable border messages.
	 *
	 * @return string[]
	 * @phpstan-return array<string, string>
	 */
	public static function placeholders(Border $border) : array{
		$targetSize = $border->getTargetRadius() * 2 + 1;
		return [
			"world" => $border->getWorldName(),
			"radius" => self::number($border->getRadius(), 0),
			"size" => self::number($border->getSize(), 0),
			"target" => self::number($border->getTargetRadius(), 0),
			"target_size" => self::number($targetSize, 0),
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
	 * @param Position|null $viewer if given and in the border's world, the distance to the edge is included
	 *
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public static function describe(Border $border, ?Position $viewer = null) : array{
		$world = $border->getWorld();
		$lines = [
			TF::GRAY . "World: " . TF::WHITE . $border->getWorldName() . ($world === null ? TF::DARK_GRAY . " (not loaded)" : ""),
			TF::GRAY . "Status: " . ($border->isEnabled() ? TF::GREEN . "Enabled" : TF::RED . "Disabled"),
			TF::GRAY . "Size: " . TF::WHITE . self::size($border) . " blocks " . TF::DARK_GRAY . "(radius " . self::number($border->getRadius(), 0) . ")",
			TF::GRAY . "Centre: " . TF::WHITE . "X " . $border->getCenterX() . ", Z " . $border->getCenterZ(),
			TF::GRAY . "Area: " . TF::WHITE . "X " . $border->getMinX() . " to " . $border->getMaxX() . ", Z " . $border->getMinZ() . " to " . $border->getMaxZ(),
			TF::GRAY . "Wall: " . TF::WHITE . self::wallBlock($border),
		];
		if($border->isResizing()){
			$lines[] = TF::GRAY . "Resizing: " . TF::YELLOW . "to " . self::targetSize($border) . TF::GRAY . " in " . TF::WHITE . self::ticks($border->getResizeTicksRemaining());
		}
		if($viewer !== null && $world !== null && $viewer->getWorld() === $world){
			$distance = $border->getDistanceToEdge($viewer);
			$lines[] = $distance >= 0 ?
				TF::GRAY . "You are " . TF::WHITE . self::number($distance) . TF::GRAY . " blocks from the edge." :
				TF::GRAY . "You are " . TF::RED . self::number(-$distance) . TF::GRAY . " blocks outside the border.";
		}
		return $lines;
	}
}
