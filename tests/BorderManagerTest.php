<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\BorderManager;
use Britt\Config\Settings;
use Britt\Main;
use PHPUnit\Framework\TestCase;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginLogger;
use pocketmine\utils\ConfigLoadException;
use function file_put_contents;
use function is_file;
use function mkdir;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class BorderManagerTest extends TestCase{

	private string $dataFolder;
	private string $file;
	private TestLogger $logger;
	private BorderManager $manager;

	protected function setUp() : void{
		$this->dataFolder = sys_get_temp_dir() . "/border-pm5-test-" . uniqid() . "/";
		mkdir($this->dataFolder);
		$this->file = $this->dataFolder . "borders.yml";

		//the manager only needs the plugin's logger for these tests
		$plugin = (new \ReflectionClass(Main::class))->newInstanceWithoutConstructor();
		$this->logger = new TestLogger();
		(new \ReflectionProperty(PluginBase::class, "logger"))->setValue($plugin, new PluginLogger($this->logger, "Border-PM5"));
		//resize announcements are turned off: they need a running server to find the players
		$settings = Settings::fromArray(["messages" => ["resize-started" => "", "resize-finished" => ""]], $this->logger);
		(new \ReflectionProperty(Main::class, "settings"))->setValue($plugin, $settings);
		$this->manager = new BorderManager($plugin, $this->file);
	}

	protected function tearDown() : void{
		if(is_file($this->file)){
			unlink($this->file);
		}
		rmdir($this->dataFolder);
	}

	private function writeBorder(string $worldName, int $radius) : void{
		file_put_contents($this->file, "$worldName:\n  center-x: 0\n  center-z: 0\n  radius: $radius\n");
	}

	public function testMissingFile() : void{
		self::assertFalse($this->manager->load());
		self::assertSame([], $this->manager->getBorders());
	}

	public function testSaveAndLoad() : void{
		$this->writeBorder("world", 40);
		self::assertTrue($this->manager->load());
		$border = $this->manager->getBorder("world");
		self::assertNotNull($border);
		$border->resizeTo(20, 100);
		$border->tick(50);
		self::assertTrue($this->manager->isDirty());
		$this->manager->saveIfDirty();
		self::assertFalse($this->manager->isDirty());

		$this->manager->load();
		$loaded = $this->manager->getBorder("world");
		self::assertNotNull($loaded);
		self::assertSame(30, $loaded->getRadius());
		self::assertTrue($loaded->isResizing(), "a timed resize carries on after loading");
		self::assertSame(20, $loaded->getTargetRadius());
	}

	public function testNumericWorldName() : void{
		$this->writeBorder("123", 40);
		$this->manager->load();
		$border = $this->manager->getBorder("123");
		self::assertNotNull($border);
		self::assertSame("123", $border->getWorldName());
		foreach($this->manager->getBorders() as $border){
			self::assertSame("123", $border->getWorldName(), "use getWorldName(), the array key is an integer");
		}
	}

	public function testBrokenFileKeepsTheCurrentBorders() : void{
		$this->writeBorder("world", 40);
		$this->manager->load();
		file_put_contents($this->file, "world:\n  radius: [unclosed\n");
		try{
			$this->manager->reload();
			self::fail("expected the broken file to be reported");
		}catch(ConfigLoadException){
			//expected
		}
		self::assertSame(40, $this->manager->getBorder("world")?->getRadius());

		//saving replaces the broken file without trying to read it
		$this->manager->getBorder("world")?->setRadius(45);
		$this->manager->save();
		$this->manager->load();
		self::assertSame(45, $this->manager->getBorder("world")?->getRadius());
	}

	public function testReloadKeepsUnsavedChanges() : void{
		$this->writeBorder("world", 40);
		$this->manager->load();
		$this->manager->getBorder("world")?->setRadius(70);
		$this->manager->reload();
		self::assertSame(70, $this->manager->getBorder("world")?->getRadius(), "the file wasn't edited, so the change is kept");
	}

	public function testReloadPrefersAnEditedFile() : void{
		$this->writeBorder("world", 40);
		$this->manager->load();
		$this->manager->getBorder("world")?->setRadius(70);
		$this->writeBorder("world", 25);
		$this->manager->reload();
		self::assertSame(25, $this->manager->getBorder("world")?->getRadius(), "the admin's edit wins");
		self::assertNotSame([], $this->logger->messages);
	}

	public function testRemovingAResizingBorderDuringTick() : void{
		file_put_contents($this->file, "a:\n  radius: 40\nb:\n  radius: 40\n");
		$this->manager->load();
		$this->manager->getBorder("a")?->resizeTo(10, 2);
		$this->manager->getBorder("b")?->resizeTo(10, 2);
		$this->manager->getBorder("a")?->setChangeListener(function() : void{
			$this->manager->removeBorder("b");
		});
		$this->manager->tick();
		self::assertFalse($this->manager->hasBorder("b"));
	}
}
