<?php

declare(strict_types=1);

namespace Britt\Border;

use function strtolower;
use function trim;

enum BorderShape : string{
	/** A square: the playable area is (2 * radius + 1) blocks wide on both axes. */
	case SQUARE = "square";
	/** A circle with the same width as the square, (2 * radius + 1) blocks across. */
	case CIRCLE = "circle";

	public static function fromName(string $name) : ?self{
		return match(strtolower(trim($name))){
			"square", "box", "cube" => self::SQUARE,
			"circle", "round", "disc", "sphere" => self::CIRCLE,
			default => null
		};
	}
}
