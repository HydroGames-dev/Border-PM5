<?php

declare(strict_types=1);

namespace Britt\Tests;

use Britt\Command\BorderCommand;
use Britt\Lang\Lang;
use PHPUnit\Framework\TestCase;
use function array_keys;
use function dirname;
use function file_get_contents;
use function glob;
use function is_string;
use function mkdir;
use function preg_match_all;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;

final class LangTest extends TestCase{

	private const BUNDLED = __DIR__ . "/../resources/lang/en.yml";

	/** Messages that aren't dotted (top-level keys). */
	private const TOP_LEVEL_KEYS = [
		"no-permission", "players-only", "no-border", "border-gone", "world-not-loaded", "radius-invalid",
		"time-invalid", "block-invalid", "center-invalid", "shape-invalid", "number-invalid", "usage"
	];

	private static function bundled() : Lang{
		$folder = sys_get_temp_dir() . "/border-pm5-lang-" . uniqid() . "/";
		mkdir($folder);
		try{
			return Lang::load($folder, self::BUNDLED, "en", true, new TestLogger());
		}finally{
			rmdir($folder);
		}
	}

	public function testPlaceholdersAndColours() : void{
		$lang = Lang::fromMessages(["en" => ["greeting" => "&aHello {name}, {name}!", "off" => ""]]);
		self::assertSame("§aHello Steve, Steve!", $lang->tr(null, "greeting", ["name" => "Steve"]));
		self::assertSame("", $lang->tr(null, "off", ["name" => "x"]));
		self::assertTrue($lang->isOff("off"));
		self::assertFalse($lang->isOff("greeting"));
		self::assertSame("missing.key", $lang->tr(null, "missing.key"), "missing messages show their key");
	}

	public function testPlaceholderValuesAreNotColourised() : void{
		$lang = Lang::fromMessages(["en" => ["death" => "{player} died"]]);
		self::assertSame("&cBob died", $lang->tr(null, "death", ["player" => "&cBob"]));
	}

	public function testMissingMessagesFallBackToEnglish() : void{
		$lang = Lang::fromMessages(["en" => ["a" => "A", "b" => "B"], "de" => ["a" => "Ä"]], "de");
		self::assertSame("de", $lang->getDefaultLanguage());
		self::assertSame("Ä", $lang->tr(null, "a"));
		self::assertSame("B", $lang->tr(null, "b"));
		self::assertSame("A", $lang->get("en", "a"));
	}

	public function testBundledFileIsNestedIntoDottedKeys() : void{
		$lang = self::bundled();
		self::assertTrue($lang->has("form.button.close"));
		self::assertTrue($lang->has("help.schedule"));
		self::assertStringContainsString("§", $lang->tr(null, "no-permission"));
	}

	/**
	 * Catches typos: every message the code asks for must be in en.yml.
	 */
	public function testEveryKeyUsedInTheCodeExists() : void{
		$lang = self::bundled();
		$src = dirname(__DIR__) . "/src/Britt/";
		$files = [
			...(glob($src . "Command/*.php") ?: []),
			...(glob($src . "Form/BorderForms.php") ?: []),
			$src . "Border/BorderGuard.php",
			$src . "Border/BorderHud.php",
			$src . "Border/BorderManager.php",
			$src . "Pregen/Pregenerator.php",
			$src . "Util/Format.php",
		];
		$checked = 0;
		foreach($files as $file){
			$code = file_get_contents($file);
			self::assertTrue(is_string($code));
			preg_match_all('/"([a-z][a-z0-9-]*(?:\.[a-z0-9-]+)+)"/', $code, $matches);
			foreach($matches[1] as $key){
				self::assertTrue($lang->has($key), "\"$key\" (used in $file) is missing from en.yml");
				++$checked;
			}
		}
		foreach(self::TOP_LEVEL_KEYS as $key){
			self::assertTrue($lang->has($key), "\"$key\" is missing from en.yml");
		}
		self::assertGreaterThan(100, $checked);

		//help lines are looked up by sub-command name
		$help = (new \ReflectionClassConstant(BorderCommand::class, "HELP"))->getValue();
		self::assertIsArray($help);
		foreach(array_keys($help) as $subCommand){
			self::assertTrue($lang->has("help.$subCommand"), "help.$subCommand is missing from en.yml");
		}
	}
}
