<?php

declare(strict_types=1);

namespace Britt\Config;

use function strtolower;
use function trim;

/**
 * What happens to players who are outside a border, for example because it shrank past them.
 */
enum OutsideMode : string{
	/** Teleport them back inside. */
	case TELEPORT = "teleport";
	/** Hurt them until they walk back inside, like vanilla Minecraft. */
	case DAMAGE = "damage";

	public static function fromConfig(string $value) : ?self{
		return match(strtolower(trim($value))){
			"teleport", "tp" => self::TELEPORT,
			"damage", "hurt" => self::DAMAGE,
			default => null
		};
	}
}
