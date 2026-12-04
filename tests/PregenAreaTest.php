<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Pregen\PregenArea;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use function count;
use function abs;
use function iterator_to_array;
use function max;
use const M_PI;

final class PregenAreaTest extends TestCase{

	public function testSquareCoversEveryChunkOfTheBorder() : void{
		$border = new Border("world", 0, 0, 100); //blocks -100 to 100: chunks -7 to 6
		$area = PregenArea::fromBorder($border, 0);
		self::assertSame(14 * 14, $area->getTotal());
		self::assertSame(14 * 14, PregenArea::getBoxSize($border, 0));
		self::assertTrue($area->includes(-7, 6));
		self::assertFalse($area->includes(7, 0));
	}

	public function testMarginAddsChunks() : void{
		$border = new Border("world", 8, 8, 7); //exactly chunk 0
		self::assertSame(1, PregenArea::fromBorder($border, 0)->getTotal());
		self::assertSame(9, PregenArea::fromBorder($border, 16)->getTotal());
	}

	public function testCircleSkipsTheCorners() : void{
		$border = new Border("world", 0, 0, 500);
		$square = PregenArea::fromBorder($border, 0)->getTotal();
		$border->setShape(BorderShape::CIRCLE);
		$area = PregenArea::fromBorder($border, 0);
		self::assertLessThan($square, $area->getTotal());
		//about pi/4 of the square, plus the chunks the edge passes through
		self::assertEqualsWithDelta($square * M_PI / 4, $area->getTotal(), $square * 0.06);
		self::assertFalse($area->includes(-32, -32), "corner chunk");
		self::assertTrue($area->includes(31, 0), "chunk on the edge");
		self::assertTrue($area->includes(0, 0));
	}

	/**
	 * @return iterable<string, array{Border, int}>
	 */
	public static function borders() : iterable{
		$round = new Border("world", 37, -150, 90);
		$round->setShape(BorderShape::CIRCLE);
		yield "square" => [new Border("world", 0, 0, 100), 0];
		yield "off-centre square with margin" => [new Border("world", 1000, -333, 77), 32];
		yield "round" => [$round, 16];
		yield "tiny" => [new Border("world", -1, -1, 1), 0];
	}

	#[DataProvider("borders")]
	public function testSpiralVisitsEveryChunkOnceStartingAtTheCentre(Border $border, int $margin) : void{
		$area = PregenArea::fromBorder($border, $margin);
		$seen = [];
		$first = null;
		foreach($area->getChunks() as [$x, $z]){
			$first ??= [$x, $z];
			self::assertTrue($area->includes($x, $z));
			self::assertArrayNotHasKey("$x:$z", $seen, "chunk $x $z is visited once");
			$seen["$x:$z"] = true;
		}
		self::assertSame($area->getTotal(), count($seen));
		self::assertSame([$border->getCenterX() >> 4, $border->getCenterZ() >> 4], $first);
	}

	public function testSpiralGetsFurtherFromTheCentre() : void{
		$area = PregenArea::fromBorder(new Border("world", 0, 0, 160), 0);
		$chunks = iterator_to_array($area->getChunks(), false);
		$last = 0;
		foreach($chunks as [$x, $z]){
			$ring = max(abs($x), abs($z));
			self::assertGreaterThanOrEqual($last, $ring);
			$last = $ring;
		}
	}
}
