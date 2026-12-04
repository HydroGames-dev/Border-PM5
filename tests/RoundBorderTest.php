<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;
use function sqrt;

final class RoundBorderTest extends TestCase{

	private static function round(int $centerX = 0, int $centerZ = 0, int $radius = 10) : Border{
		$border = new Border("world", $centerX, $centerZ, $radius);
		$border->setShape(BorderShape::CIRCLE);
		return $border;
	}

	public function testShapeNames() : void{
		self::assertSame(BorderShape::CIRCLE, BorderShape::fromName("Round"));
		self::assertSame(BorderShape::SQUARE, BorderShape::fromName(" square "));
		self::assertNull(BorderShape::fromName("triangle"));
	}

	public function testContainsIsACircleAroundTheCentreBlock() : void{
		$border = self::round();
		//the centre block's middle is 0.5, 0.5 and the edge is 10.5 blocks from it
		self::assertTrue($border->containsXZ(10.9, 0.5));
		self::assertFalse($border->containsXZ(11.1, 0.5));
		self::assertTrue($border->containsXZ(-9.9, 0.5));
		self::assertFalse($border->containsXZ(8.5, 8.5), "the corners of the square are outside");
		self::assertTrue($border->containsColumn(10, 0));
		self::assertFalse($border->containsColumn(11, 0));
		self::assertFalse($border->containsColumn(8, 8));
	}

	public function testDistanceToEdge() : void{
		$border = self::round();
		self::assertEqualsWithDelta(10.5, $border->getDistanceToEdge(new Vector3(0.5, 64, 0.5)), 0.0001);
		self::assertEqualsWithDelta(-2.0, $border->getDistanceToEdgeXZ(13.0, 0.5), 0.0001);
		self::assertEqualsWithDelta(10.5 - sqrt(50), $border->getDistanceToEdgeXZ(5.5, 5.5), 0.0001);
	}

	public function testClampMovesTowardsTheCentre() : void{
		$border = self::round(100, 100, 20);
		[$x, $z] = $border->clampXZ(200.5, 100.5, 2.0);
		self::assertEqualsWithDelta(100.5 + 18.5, $x, 0.0001);
		self::assertEqualsWithDelta(100.5, $z, 0.0001);
		self::assertTrue($border->containsXZ($x, $z));

		[$x, $z] = $border->clampXZ(105.0, 95.0, 2.0);
		self::assertSame([105.0, 95.0], [$x, $z], "already inside");
	}

	public function testInwardDirectionPointsAtTheCentre() : void{
		$border = self::round();
		$direction = $border->getInwardDirection(20.5, 0.5);
		self::assertEqualsWithDelta(-1.0, $direction->x, 0.0001);
		self::assertEqualsWithDelta(0.0, $direction->z, 0.0001);
	}

	public function testShapeIsSaved() : void{
		$border = self::round(5, 6, 70);
		$copy = Border::fromArray("world", $border->toArray());
		self::assertTrue($copy->isRound());
		self::assertSame($border->toArray(), $copy->toArray());

		$this->expectException(\InvalidArgumentException::class);
		Border::fromArray("world", ["radius" => 5, "shape" => "hexagon"]);
	}
}
