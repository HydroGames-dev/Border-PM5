<?php

declare(strict_types=1);

namespace Britt\Config;

use function strtolower;
use function trim;

enum NotificationType : string{
	case TITLE = "title";
	case ACTIONBAR = "actionbar";
	case POPUP = "popup";
	case TIP = "tip";
	case CHAT = "chat";
	case TOAST = "toast";
	case NONE = "none";

	public static function fromConfig(string $value) : ?self{
		return match(strtolower(trim($value))){
			"title" => self::TITLE,
			"actionbar", "action_bar", "action-bar" => self::ACTIONBAR,
			"popup" => self::POPUP,
			"tip" => self::TIP,
			"chat", "message" => self::CHAT,
			"toast" => self::TOAST,
			"none", "off", "" => self::NONE,
			default => null
		};
	}
}
