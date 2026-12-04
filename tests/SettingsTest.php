<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Config\NotificationType;
use Britt\Config\PushBackMode;
use Britt\Config\Settings;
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

	public function testMessagePlaceholders() : void{
		$settings = Settings::fromArray(["messages" => ["resize-started" => "&eTo {target_size} in {time}", "resize-finished" => ""]], new TestLogger());
		self::assertSame("§eTo 21 in 5m", $settings->getMessage(Settings::MESSAGE_RESIZE_STARTED, ["target_size" => 21, "time" => "5m"]));
		self::assertSame("", $settings->getMessage(Settings::MESSAGE_RESIZE_FINISHED, ["size" => 1]), "empty messages are turned off");
	}
}
