<?php

declare(strict_types=1);

namespace Britt\Tests;

use PHPUnit\Framework\TestCase;
use pocketmine\resourcepacks\ZippedResourcePack;
use function dirname;

final class ResourcePackTest extends TestCase{

	/**
	 * The plugin registers this pack automatically, so it must pass the server's validation.
	 */
	public function testBundledPackIsValid() : void{
		$pack = new ZippedResourcePack(dirname(__DIR__) . "/resources/BorderSound.zip");
		self::assertSame("BorderSound", $pack->getPackName());
		self::assertSame("29327f5b-dbdb-4c5d-a463-bceafeb65c57", $pack->getPackId());
	}
}
