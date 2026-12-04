<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Border\ParticleRenderer;
use Britt\Config\Settings;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;
use function abs;
use function count;
use function sqrt;

final class ParticleRendererTest extends TestCase{

	private static function settings(string $effect = "auto") : Settings{
		return Settings::fromArray([
			"wall" => ["view-distance" => 5, "width" => 4, "height" => 3, "particles" => ["effect" => $effect]]
		], new TestLogger());
	}

	public function testNothingFarFromTheEdge() : void{
		$border = new Border("world", 0, 0, 50);
		self::assertSame([], ParticleRenderer::calculate($border, new Vector3(0.5, 64, 0.5), self::settings()));
	}

	public function testGlareAlongTheNearestEdge() : void{
		$border = new Border("world", 0, 0, 50, wallColor: "light_blue"); //the east edge is at x = 51
		$particles = ParticleRenderer::calculate($border, new Vector3(48.5, 64, 0.5), self::settings());
		self::assertNotSame([], $particles);
		foreach($particles as [$position, $effect]){
			self::assertSame("border:glare_light_blue_x", $effect);
			self::assertSame(51.0, (float) $position->x, "on the edge line");
			self::assertLessThanOrEqual(5.0, abs($position->z - 0.5), "only near the player");
			self::assertGreaterThanOrEqual(61.0, $position->y);
			self::assertLessThanOrEqual(69.0, $position->y);
		}
		//9 blocks wide in 2-block patches, 8 blocks high in 2-block layers
		self::assertSame(5 * 4, count($particles));
	}

	public function testCornerShowsBothWalls() : void{
		$border = new Border("world", 0, 0, 50);
		$effects = [];
		foreach(ParticleRenderer::calculate($border, new Vector3(49.5, 64, -49.5), self::settings()) as [, $effect]){
			$effects[$effect] = true;
		}
		self::assertArrayHasKey("border:glare_red_x", $effects);
		self::assertArrayHasKey("border:glare_red_z", $effects);
	}

	public function testRoundBorderFollowsTheCircle() : void{
		$border = new Border("world", 0, 0, 40);
		$border->setShape(BorderShape::CIRCLE);
		$particles = ParticleRenderer::calculate($border, new Vector3(0.5, 64, 38.5), self::settings());
		self::assertNotSame([], $particles);
		foreach($particles as [$position, $effect]){
			self::assertSame("border:glare_red_r", $effect);
			$distance = sqrt(($position->x - 0.5) ** 2 + ($position->z - 0.5) ** 2);
			self::assertEqualsWithDelta(40.5, $distance, 0.001, "on the circle");
			self::assertLessThan(8.0, abs($position->x - 0.5), "only near the player");
		}
	}

	public function testCustomEffectIsDenser() : void{
		$border = new Border("world", 0, 0, 50);
		$particles = ParticleRenderer::calculate($border, new Vector3(48.5, 64, 0.5), self::settings("minecraft:villager_happy"));
		self::assertSame(9 * 8, count($particles), "one particle per block");
		self::assertSame("minecraft:villager_happy", $particles[0][1]);
	}

	public function testUnknownColourUsesTheDefault() : void{
		self::assertSame("border:glare_red_z", ParticleRenderer::getPackEffect("none", ParticleRenderer::AXIS_Z));
		self::assertSame("border:glare_red_r", ParticleRenderer::getPackEffect("sparkly", ParticleRenderer::AXIS_ROUND));
		self::assertSame("border:glare_light_gray_x", ParticleRenderer::getPackEffect("Light Grey", ParticleRenderer::AXIS_X));
	}
}
