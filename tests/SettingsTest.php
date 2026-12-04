<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\BorderShape;
use Britt\Config\BossBarMode;
use Britt\Config\NotificationType;
use Britt\Config\OutsideMode;
use Britt\Config\PushBackMode;
use Britt\Config\Settings;
use Britt\Config\WallStyle;
use PHPUnit\Framework\TestCase;
use pocketmine\utils\Config;
use function dirname;

final class SettingsTest extends TestCase{

	public function testBundledConfigLoadsWithoutWarnings() : void{
		$data = (new Config(dirname(__DIR__) . "/resources/config.yml", Config::YAML))->getAll();
		$logger = new TestLogger();
		$settings = Settings::fromArray($data, $logger);
		self::assertSame([], $logger->messages);
		self::assertSame(Settings::CONFIG_VERSION, $data["config-version"]);
		self::assertSame(50, $settings->defaultRadius);
		self::assertSame(PushBackMode::KNOCKBACK, $settings->pushBackMode);
		self::assertSame(NotificationType::TITLE, $settings->notificationType);
		self::assertSame(40, $settings->notificationCooldownTicks);
		self::assertSame(1200, $settings->autosaveIntervalTicks);
		self::assertStringContainsString("§", $settings->prefix, "& colour codes are converted");
	}

	public function testInvalidValuesFallBackWithWarnings() : void{
		$logger = new TestLogger();
		$settings = Settings::fromArray([
			"defaults" => ["radius" => "big", "wall-block" => "not_a_block"],
			"wall" => ["width" => 500],
			"push-back" => ["mode" => "explode"],
			"notification" => ["type" => "hologram"],
		], $logger);
		self::assertSame(50, $settings->defaultRadius);
		self::assertSame("stained_glass", $settings->defaultWallBlock);
		self::assertSame(16, $settings->wallWidth, "out of range values are clamped");
		self::assertSame(PushBackMode::KNOCKBACK, $settings->pushBackMode);
		self::assertSame(NotificationType::TITLE, $settings->notificationType);
		self::assertCount(5, $logger->messages);
	}

	public function testNewSectionsDefaults() : void{
		$settings = Settings::fromArray([], new TestLogger());
		self::assertSame(BorderShape::SQUARE, $settings->defaultShape);
		self::assertSame(WallStyle::BOTH, $settings->wallStyle);
		self::assertSame(Settings::PARTICLE_EFFECT_AUTO, $settings->particleEffect);
		self::assertSame(OutsideMode::TELEPORT, $settings->outsideMode);
		self::assertSame(BossBarMode::ACTIVE, $settings->bossBarMode);
		self::assertSame([300, 60, 30, 10, 5, 4, 3, 2, 1], $settings->scheduleWarnings);
		self::assertSame("en", $settings->language);
	}

	public function testScheduleWarningsAreSortedAndDeduplicated() : void{
		$logger = new TestLogger();
		$settings = Settings::fromArray(["schedule" => ["warnings" => [5, 60, 5]], "outside" => ["mode" => "damage"]], $logger);
		self::assertSame([60, 5], $settings->scheduleWarnings);
		self::assertSame(OutsideMode::DAMAGE, $settings->outsideMode);
		self::assertSame([], $logger->messages);

		$settings = Settings::fromArray(["schedule" => ["warnings" => [5, 0, "x"]], "boss-bar" => ["color" => "rainbow"]], $logger);
		self::assertSame([300, 60, 30, 10, 5, 4, 3, 2, 1], $settings->scheduleWarnings, "invalid lists use the default");
		self::assertSame("red", $settings->bossBarColor);
		self::assertCount(2, $logger->messages);
	}
}
