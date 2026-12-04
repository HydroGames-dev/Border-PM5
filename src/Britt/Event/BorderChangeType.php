<?php

declare(strict_types=1);

namespace Britt\Event;

enum BorderChangeType{
	/** A border was added to a world. */
	case CREATED;
	/** A border's radius, centre, wall or enabled state changed (including each step of a timed resize). */
	case UPDATED;
	/** A border was removed from a world. */
	case REMOVED;
}
