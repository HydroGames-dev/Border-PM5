<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Border\PlayerSession;
use Britt\Border\WallRenderer;
use Britt\Config\Settings;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;
use pocketmine\world\World;
use function abs;

final class WallRendererTest extends TestCase{

	private static function world() : World{
		//only the height limits are used when only-replace-air is off
		$world = (new \ReflectionClass(World::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(World::class, "minY"))->setValue($world, -64);
		(new \ReflectionProperty(World::class, "maxY"))->setValue($world, 320);
		return $world;
	}

	private static function settings() : Settings{
		return Settings::fromArray([
			"wall" => ["view-distance" => 5, "width" => 4, "height" => 3, "only-replace-air" => false]
		], new TestLogger());
	}

	public function testNothingFarFromTheEdge() : void{
		$border = new Border("world", 0, 0, 50);
		self::assertSame([], WallRenderer::calculate($border, self::world(), new Vector3(0.5, 64, 0.5), self::settings()));
	}

	public function testWallIsDrawnJustOutsideTheNearestEdge() : void{
		$border = new Border("world", 100, 100, 50); //x from 50 to 150
		$blocks = WallRenderer::calculate($border, self::world(), new Vector3(148.5, 70, 100.5), self::settings());
		self::assertCount(9 * 7, $blocks, "9 blocks wide (4 each side) and 7 high (3 above and below)");
		foreach($blocks as $hash => $block){
			self::assertSame(151, $block->getFloorX());
			self::assertGreaterThanOrEqual(96, $block->getFloorZ());
			self::assertLessThanOrEqual(104, $block->getFloorZ());
			self::assertGreaterThanOrEqual(67, $block->getFloorY());
			self::assertLessThanOrEqual(73, $block->getFloorY());
			self::assertSame(World::blockHash($block->getFloorX(), $block->getFloorY(), $block->getFloorZ()), $hash);
			self::assertFalse($border->contains($block), "wall blocks must never be inside the border");
		}
	}

	public function testCornerDrawsBothWalls() : void{
		$border = new Border("world", 0, 0, 10);
		$blocks = WallRenderer::calculate($border, self::world(), new Vector3(9.5, 70, 9.5), self::settings());
		$xs = [];
		$zs = [];
		foreach($blocks as $block){
			if($block->getFloorX() === 11){
				$xs[] = $block;
			}
			if($block->getFloorZ() === 11){
				$zs[] = $block;
			}
		}
		self::assertNotEmpty($xs);
		self::assertNotEmpty($zs);
		//each wall is clipped to the corner, so it is 4 to the left + the player's column + 2 up to the corner
		self::assertCount((4 + 1 + 2) * 7, $xs);
		self::assertCount(count($xs) + count($zs) - 7, $blocks, "the corner column is shared, not duplicated");
	}

	public function testWallIsClippedToTheWorldHeight() : void{
		$border = new Border("world", 0, 0, 10);
		$blocks = WallRenderer::calculate($border, self::world(), new Vector3(10.5, 318, 0.5), self::settings());
		foreach($blocks as $block){
			self::assertLessThan(320, $block->getFloorY());
		}
		self::assertCount(9 * 5, $blocks, "only 315 to 319 fit");
	}

	public function testWalkingAlongTheWallOnlySendsTheChanges() : void{
		$border = new Border("world", 0, 0, 50);
		$world = self::world();
		$settings = self::settings();
		$session = new PlayerSession();

		$first = WallRenderer::calculate($border, $world, new Vector3(49.5, 70, 0.5), $settings);
		[$draw, $restore] = WallRenderer::diff($session, "world", $first, 7);
		self::assertCount(count($first), $draw, "the first update draws the whole wall");
		self::assertSame([], $restore);

		//one block along the wall: one new column at the front, one old column restored at the back
		$second = WallRenderer::calculate($border, $world, new Vector3(49.5, 70, 1.5), $settings);
		[$draw, $restore] = WallRenderer::diff($session, "world", $second, 7);
		self::assertCount(7, $draw);
		self::assertCount(7, $restore);
		foreach($draw as $block){
			self::assertSame(5, $block->getFloorZ());
		}
		foreach($restore as $block){
			self::assertSame(-4, $block->getFloorZ());
		}

		//standing still sends nothing
		[$draw, $restore] = WallRenderer::diff($session, "world", $second, 7);
		self::assertSame([], $draw);
		self::assertSame([], $restore);

		//walking away restores everything
		[$draw, $restore] = WallRenderer::diff($session, "world", [], 7);
		self::assertSame([], $draw);
		self::assertCount(count($second), $restore);
		self::assertSame([], $session->wallBlocks);
		self::assertNull($session->wallWorld);
	}

	public function testChangingTheWallBlockRedrawsEverything() : void{
		$border = new Border("world", 0, 0, 50);
		$blocks = WallRenderer::calculate($border, self::world(), new Vector3(49.5, 70, 0.5), self::settings());
		$session = new PlayerSession();
		WallRenderer::diff($session, "world", $blocks, 7);
		[$draw, $restore] = WallRenderer::diff($session, "world", $blocks, 8);
		self::assertCount(count($blocks), $draw);
		self::assertSame([], $restore);
	}

	public function testBlocksFromAnotherWorldAreForgotten() : void{
		$border = new Border("world", 0, 0, 50);
		$blocks = WallRenderer::calculate($border, self::world(), new Vector3(49.5, 70, 0.5), self::settings());
		$session = new PlayerSession();
		WallRenderer::diff($session, "world", $blocks, 7);
		[$draw, $restore] = WallRenderer::diff($session, "nether", $blocks, 7);
		self::assertCount(count($blocks), $draw, "the client dropped the old world's blocks, so draw them again");
		self::assertSame([], $restore, "never restore positions in a different world");
	}

	public function testRoundWallFollowsTheCircle() : void{
		$border = new Border("world", 0, 0, 20);
		$border->setShape(BorderShape::CIRCLE);
		self::assertSame([], WallRenderer::calculate($border, self::world(), new Vector3(0.5, 64, 0.5), self::settings()));

		$blocks = WallRenderer::calculate($border, self::world(), new Vector3(3.5, 64, 18.5), self::settings());
		self::assertNotSame([], $blocks);
		foreach($blocks as $block){
			$x = (int) $block->x;
			$z = (int) $block->z;
			self::assertFalse($border->containsColumn($x, $z), "the wall is outside the border");
			self::assertTrue(WallRenderer::isRingColumn($border, $x, $z), "and right next to it");
			self::assertLessThanOrEqual(6.0, abs($x + 0.5 - 3.5), "near the player");
			self::assertGreaterThanOrEqual(61, (int) $block->y);
			self::assertLessThanOrEqual(67, (int) $block->y);
		}
	}
}
