<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\WallBlockParser;
use PHPUnit\Framework\TestCase;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\utils\Colored;
use pocketmine\block\utils\DyeColor;

final class WallBlockParserTest extends TestCase{

	public function testColouredBlock() : void{
		$block = WallBlockParser::parse("stained_glass", "light_blue");
		self::assertSame(BlockTypeIds::STAINED_GLASS, $block->getTypeId());
		self::assertInstanceOf(Colored::class, $block);
		self::assertSame(DyeColor::LIGHT_BLUE, $block->getColor());
	}

	/**
	 * 0.0.x's default config used this block with "red".
	 */
	public function testLegacyDefaultBlock() : void{
		$block = WallBlockParser::parse("stained_hardened_glass", "red");
		self::assertInstanceOf(Colored::class, $block);
		self::assertSame(DyeColor::RED, $block->getColor());
	}

	/**
	 * 0.0.x crashed when a colour was set for a block without colours.
	 */
	public function testColourIsIgnoredForBlocksWithoutColours() : void{
		self::assertSame(BlockTypeIds::GLASS, WallBlockParser::parse("glass", "red")->getTypeId());
		self::assertSame(BlockTypeIds::BARRIER, WallBlockParser::parse("barrier", "none")->getTypeId());
	}

	public function testUnknownBlock() : void{
		$this->expectException(\InvalidArgumentException::class);
		WallBlockParser::parse("not_a_real_block");
	}

	public function testItemThatIsNotABlock() : void{
		$this->expectException(\InvalidArgumentException::class);
		WallBlockParser::parse("diamond_sword");
	}

	public function testUnknownColour() : void{
		$this->expectException(\InvalidArgumentException::class);
		WallBlockParser::parse("stained_glass", "rainbow");
	}

	public function testColourNames() : void{
		self::assertSame("light_gray", WallBlockParser::normalizeColor("Light Grey"));
		self::assertSame("none", WallBlockParser::normalizeColor(""));
		self::assertTrue(WallBlockParser::isValidColor("NONE"));
		self::assertFalse(WallBlockParser::isValidColor("rainbow"));
		$names = WallBlockParser::getColorNames();
		self::assertSame("none", $names[0]);
		self::assertCount(17, $names);
	}
}
