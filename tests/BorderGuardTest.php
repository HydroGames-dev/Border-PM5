<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Border\BorderGuard;
use Britt\Config\Settings;
use PHPUnit\Framework\TestCase;

final class BorderGuardTest extends TestCase{

	public function testOutsideDamage() : void{
		$settings = Settings::fromArray(["outside" => ["damage-buffer" => 5, "damage-per-block" => 0.5, "min-damage" => 1]], new TestLogger());
		self::assertSame(0.0, BorderGuard::getOutsideDamage(-3, $settings), "inside");
		self::assertSame(0.0, BorderGuard::getOutsideDamage(4.9, $settings), "within the buffer");
		self::assertSame(1.0, BorderGuard::getOutsideDamage(6, $settings), "at least the minimum");
		self::assertSame(5.0, BorderGuard::getOutsideDamage(15, $settings), "grows with the distance");
	}

	public function testNoBufferHurtsAtOnce() : void{
		$settings = Settings::fromArray(["outside" => ["damage-buffer" => 0, "damage-per-block" => 0.2, "min-damage" => 0.5]], new TestLogger());
		self::assertSame(0.5, BorderGuard::getOutsideDamage(0.1, $settings));
		self::assertSame(0.0, BorderGuard::getOutsideDamage(0, $settings));
	}
}
