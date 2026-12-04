<?php

declare(strict_types=1);

namespace Britt\Event;

use Britt\Border\Border;
use pocketmine\event\Event;

/**
 * Called after a border is created, changed or removed.
 * Useful for keeping scoreboards, boss bars or other displays in sync with a border.
 */
final class BorderChangeEvent extends Event{

	public function __construct(
		private readonly Border $border,
		private readonly BorderChangeType $type
	){}

	public function getBorder() : Border{
		return $this->border;
	}

	public function getType() : BorderChangeType{
		return $this->type;
	}
}
