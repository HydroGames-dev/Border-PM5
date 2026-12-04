<?php

declare(strict_types=1);

namespace Britt\Config;

use function strtolower;
use function trim;

enum PushBackMode : string{
	/** Cancel the movement and bounce the player back inside. */
	case KNOCKBACK = "knockback";
	/** Teleport the player back inside. */
	case TELEPORT = "teleport";

	public static function fromConfig(string $value) : ?self{
		return match(strtolower(trim($value))){
			"knockback", "bounce" => self::KNOCKBACK,
			"teleport", "tp" => self::TELEPORT,
			default => null
		};
	}
}
