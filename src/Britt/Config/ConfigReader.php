<?php

declare(strict_types=1);

namespace Britt\Config;

use function explode;
use function implode;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function max;
use function min;

/**
 * Reads typed values from a parsed config, logging a clear warning and using a default for invalid values
 * instead of crashing the plugin.
 */
final class ConfigReader{

	/**
	 * @param mixed[] $data
	 */
	public function __construct(
		private readonly array $data,
		private readonly \Logger $logger,
		private readonly string $fileName = "config.yml"
	){}

	private function find(string $path) : mixed{
		$value = $this->data;
		foreach(explode(".", $path) as $key){
			if(!is_array($value) || !isset($value[$key])){
				return null;
			}
			$value = $value[$key];
		}
		return $value;
	}

	private function warn(string $path, string $expected, string $default) : void{
		$this->logger->warning("$this->fileName: \"$path\" must be $expected. Using $default instead.");
	}

	public function getBool(string $path, bool $default) : bool{
		$value = $this->find($path);
		if($value === null){
			return $default;
		}
		if(!is_bool($value)){
			$this->warn($path, "true or false", $default ? "true" : "false");
			return $default;
		}
		return $value;
	}

	public function getInt(string $path, int $default, int $min, int $max) : int{
		$value = $this->find($path);
		if($value === null){
			return $default;
		}
		if(!is_int($value)){
			$this->warn($path, "a whole number between $min and $max", (string) $default);
			return $default;
		}
		if($value < $min || $value > $max){
			$clamped = max($min, min($max, $value));
			$this->warn($path, "between $min and $max", (string) $clamped);
			return $clamped;
		}
		return $value;
	}

	public function getFloat(string $path, float $default, float $min, float $max) : float{
		$value = $this->find($path);
		if($value === null){
			return $default;
		}
		if(!is_int($value) && !is_float($value)){
			$this->warn($path, "a number between $min and $max", (string) $default);
			return $default;
		}
		$value = (float) $value;
		if($value < $min || $value > $max){
			$clamped = max($min, min($max, $value));
			$this->warn($path, "between $min and $max", (string) $clamped);
			return $clamped;
		}
		return $value;
	}

	/**
	 * @param int[] $default
	 * @phpstan-param list<int> $default
	 *
	 * @return int[]
	 * @phpstan-return list<int>
	 */
	public function getIntList(string $path, array $default, int $min, int $max) : array{
		$value = $this->find($path);
		if($value === null){
			return $default;
		}
		$defaultText = "[" . implode(", ", $default) . "]";
		if(!is_array($value)){
			$this->warn($path, "a list of whole numbers", $defaultText);
			return $default;
		}
		$list = [];
		foreach($value as $item){
			if(!is_int($item) || $item < $min || $item > $max){
				$this->warn($path, "a list of whole numbers between $min and $max", $defaultText);
				return $default;
			}
			$list[] = $item;
		}
		return $list;
	}

	public function getString(string $path, string $default) : string{
		$value = $this->find($path);
		if($value === null){
			return $default;
		}
		if(is_int($value) || is_float($value)){
			return (string) $value;
		}
		if(!is_string($value)){
			$this->warn($path, "text", "\"$default\"");
			return $default;
		}
		return $value;
	}
}
