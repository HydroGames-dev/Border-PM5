<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\ParticleRenderer;
use Britt\Border\WallBlockParser;
use PHPUnit\Framework\TestCase;
use pocketmine\resourcepacks\ZippedResourcePack;
use function dirname;
use function is_array;
use function json_decode;
use function str_replace;
use const JSON_THROW_ON_ERROR;

final class ResourcePackTest extends TestCase{

	private const PACK = __DIR__ . "/../resources/BorderPack.zip";

	/**
	 * The plugin registers this pack automatically, so it must pass the server's validation.
	 */
	public function testBundledPackIsValid() : void{
		$pack = new ZippedResourcePack(dirname(__DIR__) . "/resources/BorderPack.zip");
		self::assertSame("Border-PM5", $pack->getPackName());
		//the same ID as the old BorderSound pack, so the plugin can replace an installed copy of it
		self::assertSame("29327f5b-dbdb-4c5d-a463-bceafeb65c57", $pack->getPackId());
		self::assertSame("2.0.0", $pack->getPackVersion());
	}

	/**
	 * Every effect name the plugin can send must exist in the pack, or players see nothing.
	 */
	public function testEveryParticleEffectExists() : void{
		$zip = new \ZipArchive();
		self::assertTrue($zip->open(self::PACK));
		self::assertNotFalse($zip->locateName("textures/particle/border_glare.png"));
		self::assertNotFalse($zip->locateName("sounds/random/border.ogg"));

		$colors = WallBlockParser::getColorNames();
		$colors[] = "made-up colour"; //falls back to the default colour
		foreach($colors as $color){
			foreach([ParticleRenderer::AXIS_X, ParticleRenderer::AXIS_Z, ParticleRenderer::AXIS_ROUND] as $axis){
				$identifier = ParticleRenderer::getPackEffect($color, $axis);
				$file = "particles/" . str_replace("border:", "border_", $identifier) . ".json";
				$contents = $zip->getFromName($file);
				self::assertIsString($contents, "$file is in the pack");
				$json = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
				self::assertTrue(is_array($json));
				self::assertSame($identifier, $json["particle_effect"]["description"]["identifier"] ?? null);
			}
		}
		$zip->close();
	}
}
