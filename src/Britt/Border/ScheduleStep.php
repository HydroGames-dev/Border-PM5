<?php

declare(strict_types=1);

namespace Britt\Border;

/**
 * One step of a shrink schedule: wait, then resize the border to a radius over some time.
 */
final class ScheduleStep{

	/** Longest wait or resize time of a step: 24 hours. */
	public const MAX_TICKS = 24 * 60 * 60 * 20;

	/**
	 * @param int $waitTicks     how long to wait (after the schedule starts, or after the previous step's resize finished)
	 * @param int $radius        the radius to resize to
	 * @param int $durationTicks how long the resize takes; 0 resizes immediately
	 *
	 * @throws \InvalidArgumentException if a value is out of range
	 */
	public function __construct(
		public readonly int $waitTicks,
		public readonly int $radius,
		public readonly int $durationTicks
	){
		if($waitTicks < 0 || $waitTicks > self::MAX_TICKS || $durationTicks < 0 || $durationTicks > self::MAX_TICKS){
			throw new \InvalidArgumentException("Schedule times must be from 0 to 24 hours");
		}
		Border::checkRadius($radius);
	}
}
