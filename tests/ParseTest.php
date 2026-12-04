<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Util\Format;
use Britt\Util\Parse;
use PHPUnit\Framework\TestCase;

final class ParseTest extends TestCase{

	public function testInt() : void{
		self::assertSame(50, Parse::int("50"));
		self::assertSame(-120, Parse::int(" -120 "));
		self::assertSame(1000, Parse::int("1,000"));
		self::assertSame(1000, Parse::int("1_000"));
		self::assertNull(Parse::int("50.5"));
		self::assertNull(Parse::int("abc"));
		self::assertNull(Parse::int(""));
		self::assertNull(Parse::int("99999999999"));
	}

	public function testDuration() : void{
		self::assertSame(90, Parse::duration("90"));
		self::assertSame(90, Parse::duration("90s"));
		self::assertSame(300, Parse::duration("5m"));
		self::assertSame(5400, Parse::duration("1h30m"));
		self::assertSame(150, Parse::duration("2m 30s"));
		self::assertSame(0, Parse::duration("0"));
		self::assertNull(Parse::duration(""));
		self::assertNull(Parse::duration("soon"));
		self::assertNull(Parse::duration("5x"));
	}

	public function testFormatDuration() : void{
		self::assertSame("45s", Format::duration(45));
		self::assertSame("2m 30s", Format::duration(150));
		self::assertSame("5m", Format::duration(300));
		self::assertSame("1h 5m", Format::duration(3900));
		self::assertSame("2h", Format::duration(7200));
	}
}
