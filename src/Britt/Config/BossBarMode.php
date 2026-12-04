<?php

declare(strict_types=1);

namespace Britt\Config;

use function strtolower;
use function trim;

enum BossBarMode : string{
	/** Whenever the player is in a world with an enabled border. */
	case ALWAYS = "always";
	/** Only while the border is resizing or its shrink schedule is running. */
	case ACTIVE = "active";

	public static function fromConfig(string $value) : ?self{
		return match(strtolower(trim($value))){
			"always" => self::ALWAYS,
			"active", "changes", "resizing" => self::ACTIVE,
			default => null
		};
	}
}
