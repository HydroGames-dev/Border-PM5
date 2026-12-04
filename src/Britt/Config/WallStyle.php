<?php

declare(strict_types=1);

namespace Britt\Config;

use function strtolower;
use function trim;

enum WallStyle : string{
	/** A wall of client-side blocks, which also stops players client-side. */
	case BLOCKS = "blocks";
	/** Glowing particles along the edge. */
	case PARTICLES = "particles";
	case BOTH = "both";
	case NONE = "none";

	public static function fromConfig(string $value) : ?self{
		return match(strtolower(trim($value))){
			"blocks", "block" => self::BLOCKS,
			"particles", "particle" => self::PARTICLES,
			"both", "all" => self::BOTH,
			"none", "off", "false" => self::NONE,
			default => null
		};
	}

	public function hasBlocks() : bool{
		return $this === self::BLOCKS || $this === self::BOTH;
	}

	public function hasParticles() : bool{
		return $this === self::PARTICLES || $this === self::BOTH;
	}
}
