<?php

declare(strict_types=1);

namespace Britt\Form;

use function is_bool;
use function is_int;
use function is_string;
use function trim;

/**
 * The values a player submitted in a {@link CustomForm}, by element key.
 */
final class CustomFormResponse{

	/**
	 * @param mixed[] $values
	 * @phpstan-param array<string, string|bool|int> $values
	 */
	public function __construct(private readonly array $values){}

	public function getString(string $key) : string{
		$value = $this->values[$key] ?? null;
		if(!is_string($value)){
			throw new \InvalidArgumentException("\"$key\" is not an input");
		}
		return trim($value);
	}

	public function getBool(string $key) : bool{
		$value = $this->values[$key] ?? null;
		if(!is_bool($value)){
			throw new \InvalidArgumentException("\"$key\" is not a toggle");
		}
		return $value;
	}

	public function getInt(string $key) : int{
		$value = $this->values[$key] ?? null;
		if(!is_int($value)){
			throw new \InvalidArgumentException("\"$key\" is not a dropdown");
		}
		return $value;
	}

	public function has(string $key) : bool{
		return isset($this->values[$key]);
	}
}
