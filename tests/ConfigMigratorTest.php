<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Config\ConfigMigrator;
use Britt\Config\Settings;
use PHPUnit\Framework\TestCase;
use pocketmine\utils\Config;
use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class ConfigMigratorTest extends TestCase{

	private string $dataFolder;

	protected function setUp() : void{
		$this->dataFolder = sys_get_temp_dir() . "/border-pm5-test-" . uniqid() . "/";
		mkdir($this->dataFolder);
	}

	protected function tearDown() : void{
		foreach(glob($this->dataFolder . "*") ?: [] as $file){
			unlink($file);
		}
		if(is_dir($this->dataFolder)){
			rmdir($this->dataFolder);
		}
	}

	private function migrator(TestLogger $logger) : ConfigMigrator{
		return new ConfigMigrator($this->dataFolder, dirname(__DIR__) . "/resources/config.yml", $logger);
	}

	public function testUpgradesTheOldConfig() : void{
		//the config.yml written by Border-PM5 0.0.2
		file_put_contents($this->dataFolder . "config.yml", <<<YAML
border-size: 300
world-foldername: "UHC-World"
border-blockName: "stained_hardened_glass"
border-blockData: "blue"
teleport-radius: 4.0
YAML);
		$logger = new TestLogger();
		$border = $this->migrator($logger)->migrate();

		self::assertNotNull($border);
		self::assertSame("UHC-World", $border->getWorldName());
		self::assertSame(300, $border->getRadius());
		self::assertSame(0, $border->getCenterX(), "0.0.x enforced the border around X=0 Z=0");
		self::assertSame(0, $border->getCenterZ());
		self::assertSame("stained_hardened_glass", $border->getWallBlockName());
		self::assertSame("blue", $border->getWallColor());

		self::assertTrue(file_exists($this->dataFolder . "config.v1.yml"), "the old file is kept as a backup");
		$newConfig = (new Config($this->dataFolder . "config.yml", Config::YAML))->getAll();
		self::assertSame(Settings::CONFIG_VERSION, $newConfig["config-version"]);
		self::assertSame(4.0, $newConfig["push-back"]["teleport-distance"], "teleport-radius is carried over");
		self::assertCount(1, $logger->messages);

		//once upgraded, nothing happens on the next start
		self::assertNull($this->migrator($logger)->migrate());
	}

	public function testOldConfigWithoutColour() : void{
		file_put_contents($this->dataFolder . "config.yml", "border-size: 50\nworld-foldername: world\nborder-blockName: bedrock\nborder-blockData: none\n");
		$border = $this->migrator(new TestLogger())->migrate();
		self::assertNotNull($border);
		self::assertSame("none", $border->getWallColor());
	}

	public function testCurrentConfigWithoutVersionIsLeftAlone() : void{
		$contents = "prefix: \"[Border] \"\nwall:\n  view-distance: 8\n";
		file_put_contents($this->dataFolder . "config.yml", $contents);
		self::assertNull($this->migrator(new TestLogger())->migrate());
		self::assertSame($contents, file_get_contents($this->dataFolder . "config.yml"));
		self::assertFalse(file_exists($this->dataFolder . "config.v1.yml"));
	}

	public function testVersionWrittenAsTextIsUnderstood() : void{
		file_put_contents($this->dataFolder . "config.yml", "config-version: \"2\"\nborder-size: 300\n");
		self::assertNull($this->migrator(new TestLogger())->migrate());
		self::assertFalse(file_exists($this->dataFolder . "config.v1.yml"));
	}

	public function testFreshInstallIsLeftAlone() : void{
		self::assertNull($this->migrator(new TestLogger())->migrate());
		self::assertFalse(file_exists($this->dataFolder . "config.yml"));
	}
}
