<?php

declare(strict_types=1);

namespace Britt\Border;

use pocketmine\math\Vector3;

/**
 * @internal Per-player border state.
 */
final class PlayerSession{

	/**
	 * Fake wall blocks currently shown to the player, keyed by World::blockHash().
	 * @var Vector3[]
	 * @phpstan-var array<int, Vector3>
	 */
	public array $wallBlocks = [];
	/** World the fake wall blocks were sent in. */
	public ?string $wallWorld = null;
	/** Network runtime ID of the block the wall was drawn with. */
	public int $wallRuntimeId = -1;
	/** Set when the wall must be recalculated even if the player hasn't moved to another block. */
	public bool $needsRefresh = true;
	/**
	 * Blocks the player clicked near the wall since the last tick, whose surroundings the server may have overwritten.
	 * @var Vector3[]
	 * @phpstan-var array<int, Vector3>
	 */
	public array $repairPositions = [];
	/** Server tick of the last push-back notification. */
	public int $lastNotificationTick = -1_000_000;
	/** Server tick of the last "you can't build/teleport there" message. */
	public int $lastProtectionMessageTick = -1_000_000;
}
