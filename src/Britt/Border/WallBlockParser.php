<?php

declare(strict_types=1);

namespace Britt\Border;

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\utils\Colored;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\StringToItemParser;
use function str_replace;
use function strtolower;
use function trim;

/**
 * Turns the user-facing "wall block" + "wall colour" settings into a Block.
 */
final class WallBlockParser{

	public const DEFAULT_BLOCK = "stained_glass";
	public const DEFAULT_COLOR = "red";
	public const NO_COLOR = "none";

	private function __construct(){
		//NOOP
	}

	/**
	 * Colour names accepted by {@link parse()}, starting with "none".
	 *
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public static function getColorNames() : array{
		$names = [self::NO_COLOR];
		foreach(DyeColor::cases() as $color){
			$names[] = strtolower($color->name);
		}
		return $names;
	}

	public static function normalizeColor(string $color) : string{
		$color = str_replace([" ", "-"], "_", strtolower(trim($color)));
		return match($color){
			"", "null", "default" => self::NO_COLOR,
			"grey" => "gray",
			"light_grey", "silver" => "light_gray",
			default => $color
		};
	}

	public static function parseColor(string $color) : ?DyeColor{
		$color = self::normalizeColor($color);
		foreach(DyeColor::cases() as $case){
			if(strtolower($case->name) === $color){
				return $case;
			}
		}
		return null;
	}

	public static function isValidColor(string $color) : bool{
		return self::normalizeColor($color) === self::NO_COLOR || self::parseColor($color) !== null;
	}

	/**
	 * @param string $blockName any block name the server understands, e.g. "glass", "barrier" or "red_wool"
	 * @param string $color     a dye colour name, or "none" to use the block as-is. Ignored for blocks without colours.
	 *
	 * @throws \InvalidArgumentException if the block or colour is not recognised
	 */
	public static function parse(string $blockName, string $color = self::NO_COLOR) : Block{
		$item = StringToItemParser::getInstance()->parse($blockName);
		if($item === null){
			throw new \InvalidArgumentException("Unknown block \"$blockName\"");
		}
		$block = $item->getBlock();
		if($block->getTypeId() === BlockTypeIds::AIR){
			throw new \InvalidArgumentException("\"$blockName\" is not a placeable block");
		}

		if(self::normalizeColor($color) !== self::NO_COLOR){
			$dyeColor = self::parseColor($color) ?? throw new \InvalidArgumentException("Unknown colour \"$color\"");
			if($block instanceof Colored){
				$block->setColor($dyeColor);
			}
		}
		return $block;
	}

	public static function getFallbackBlock() : Block{
		return VanillaBlocks::STAINED_GLASS()->setColor(DyeColor::RED);
	}
}
