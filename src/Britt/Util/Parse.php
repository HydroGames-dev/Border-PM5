<?php

declare(strict_types=1);

namespace Britt\Util;

use function preg_match;
use function str_replace;
use function strtolower;
use function trim;

/**
 * Parses numbers typed by players in commands and forms.
 */
final class Parse{

	private function __construct(){
		//NOOP
	}

	/**
	 * Parses a whole number like "50", "-120", "1,000" or "1_000". Returns null if the text isn't a whole number.
	 */
	public static function int(string $value) : ?int{
		$value = str_replace([",", "_", " "], "", trim($value));
		if(preg_match('/^[+-]?\d{1,10}$/', $value) !== 1){
			return null;
		}
		return (int) $value;
	}

	/**
	 * Parses a duration like "90", "90s", "5m", "1h30m" or "2m 30s" into seconds.
	 * A plain number is read as seconds. Returns null if the text isn't a duration.
	 */
	public static function duration(string $value) : ?int{
		$value = str_replace(" ", "", strtolower(trim($value)));
		if($value === "" || preg_match('/^(?:(\d{1,4})h)?(?:(\d{1,6})m)?(?:(\d{1,7})s?)?$/', $value, $matches) !== 1){
			return null;
		}
		$hours = (int) ($matches[1] ?? 0);
		$minutes = (int) ($matches[2] ?? 0);
		$seconds = (int) ($matches[3] ?? 0);
		return $hours * 3600 + $minutes * 60 + $seconds;
	}
}
