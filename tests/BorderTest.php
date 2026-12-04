<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\Border;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;

final class BorderTest extends TestCase{

	public function testBoundsAreAroundTheCentre() : void{
		$border = new Border("world", 10, -20, 50);
		self::assertSame(-40, $border->getMinX());
		self::assertSame(60, $border->getMaxX());
		self::assertSame(-70, $border->getMinZ());
		self::assertSame(30, $border->getMaxZ());
		self::assertSame(101, $border->getSize());
	}

	/**
	 * 0.0.x enforced the border around X=0 Z=0 even when the centre was elsewhere.
	 */
	public function testBorderFollowsItsCentre() : void{
		$border = new Border("world", 256, 256, 50);
		self::assertTrue($border->contains(new Vector3(256, 64, 256)));
		self::assertFalse($border->contains(new Vector3(0, 64, 0)));
	}

	public function testContainsUsesWholeEdgeBlocks() : void{
		$border = new Border("world", 0, 0, 10);
		self::assertTrue($border->containsXZ(10.99, 0));
		self::assertFalse($border->containsXZ(11.0, 0));
		self::assertTrue($border->containsXZ(-10.0, 0));
		self::assertFalse($border->containsXZ(-10.01, 0));
		self::assertTrue($border->containsXZ(0, 10.5));
		self::assertFalse($border->containsXZ(0, -11));
	}

	public function testDistanceToEdge() : void{
		$border = new Border("world", 0, 0, 10);
		self::assertEqualsWithDelta(10.5, $border->getDistanceToEdgeXZ(0.5, 0.5), 1e-9);
		self::assertEqualsWithDelta(1.0, $border->getDistanceToEdgeXZ(10.0, 0.5), 1e-9);
		self::assertEqualsWithDelta(-3.0, $border->getDistanceToEdgeXZ(14.0, 0.5), 1e-9);
		//outside a corner: straight-line distance to the corner
		self::assertEqualsWithDelta(-5.0, $border->getDistanceToEdgeXZ(14.0, 15.0), 1e-9);
	}

	public function testClampMovesInsideWithMargin() : void{
		$border = new Border("world", 0, 0, 10);
		[$x, $z] = $border->clampXZ(100, -100, 2.0);
		self::assertEqualsWithDelta(9.0, $x, 1e-9);
		self::assertEqualsWithDelta(-8.0, $z, 1e-9);
		self::assertTrue($border->containsXZ($x, $z));

		//positions already far enough inside are left alone
		self::assertSame([3.25, -4.5], $border->clampXZ(3.25, -4.5, 2.0));
	}

	public function testClampOnATinyBorderUsesTheCentre() : void{
		$border = new Border("world", 5, 5, 1);
		[$x, $z] = $border->clampXZ(50, 50, 8.0);
		self::assertEqualsWithDelta(5.5, $x, 1e-9);
		self::assertEqualsWithDelta(5.5, $z, 1e-9);
		self::assertTrue($border->containsXZ($x, $z));
	}

	public function testInwardDirection() : void{
		$border = new Border("world", 0, 0, 10);
		$east = $border->getInwardDirection(12, 0.5);
		self::assertEqualsWithDelta(-1.0, $east->x, 1e-9);
		self::assertEqualsWithDelta(0.0, $east->z, 1e-9);

		$corner = $border->getInwardDirection(-12, 12);
		self::assertEqualsWithDelta(M_SQRT1_2, $corner->x, 1e-9);
		self::assertEqualsWithDelta(-M_SQRT1_2, $corner->z, 1e-9);
	}

	public function testRejectsInvalidRadius() : void{
		$this->expectException(\InvalidArgumentException::class);
		new Border("world", 0, 0, 0);
	}

	public function testRejectsInvalidCentre() : void{
		$this->expectException(\InvalidArgumentException::class);
		(new Border("world", 0, 0, 10))->setCenter(Border::MAX_COORDINATE + 1, 0);
	}

	public function testTimedResize() : void{
		$border = new Border("world", 0, 0, 100);
		$changes = 0;
		$border->setChangeListener(function() use (&$changes) : void{ ++$changes; });

		$border->resizeTo(50, 10);
		self::assertTrue($border->isResizing());
		self::assertSame(50, $border->getTargetRadius());
		self::assertSame(100, $border->getRadius());
		self::assertSame(50, $border->toArray()["radius"], "the target radius is what gets saved");

		$border->tick(5);
		self::assertSame(75, $border->getRadius());
		self::assertSame(5, $border->getResizeTicksRemaining());

		$border->tick(5);
		self::assertSame(50, $border->getRadius());
		self::assertFalse($border->isResizing());
		self::assertSame(3, $changes, "start, step and finish");

		$border->tick();
		self::assertSame(3, $changes, "no changes once finished");
	}

	public function testZeroDurationResizeIsImmediate() : void{
		$border = new Border("world", 0, 0, 100);
		$border->resizeTo(20, 0);
		self::assertFalse($border->isResizing());
		self::assertSame(20, $border->getRadius());
	}

	public function testSetRadiusStopsTimedResize() : void{
		$border = new Border("world", 0, 0, 100);
		$border->resizeTo(10, 100);
		$border->setRadius(60);
		self::assertFalse($border->isResizing());
		self::assertSame(60, $border->getRadius());
	}

	public function testListenerOnlyCalledForRealChanges() : void{
		$border = new Border("world", 1, 2, 30);
		$changes = 0;
		$border->setChangeListener(function() use (&$changes) : void{ ++$changes; });
		$border->setEnabled(true);
		$border->setCenter(1, 2);
		$border->setRadius(30);
		$border->cancelResize();
		self::assertSame(0, $changes);

		$border->setEnabled(false);
		$border->setCenter(3, 4);
		$border->setRadius(31);
		self::assertSame(3, $changes);
	}

	public function testArrayRoundTrip() : void{
		$border = new Border("UHC-World", -300, 450, 1000, false, "red_wool", "none");
		$copy = Border::fromArray("UHC-World", $border->toArray());
		self::assertSame($border->toArray(), $copy->toArray());
		self::assertSame("UHC-World", $copy->getWorldName());
		self::assertFalse($copy->isEnabled());
	}

	public function testFromArrayRejectsBadData() : void{
		$this->expectException(\InvalidArgumentException::class);
		Border::fromArray("world", ["radius" => "fifty"]);
	}
}
