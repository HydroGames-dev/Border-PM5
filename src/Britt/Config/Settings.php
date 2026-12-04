<?php

declare(strict_types=1);

namespace Britt\Config;

use Britt\Border\Border;
use Britt\Border\WallBlockParser;
use pocketmine\utils\TextFormat;
use function strtr;

/**
 * Validated, typed view of config.yml.
 */
final class Settings{

	public const CONFIG_VERSION = 2;
	/**
	 * Faster pushes can move the player over a block in one tick right after the server resets their position, which
	 * makes PocketMine ignore their movement as outdated.
	 */
	public const MAX_KNOCKBACK_STRENGTH = 0.8;

	public const MESSAGE_PUSH_BACK_TITLE = "push-back-title";
	public const MESSAGE_PUSH_BACK_SUBTITLE = "push-back-subtitle";
	public const MESSAGE_PUSH_BACK = "push-back-message";
	public const MESSAGE_RESIZE_STARTED = "resize-started";
	public const MESSAGE_RESIZE_FINISHED = "resize-finished";

	private const DEFAULT_MESSAGES = [
		self::MESSAGE_PUSH_BACK_TITLE => "&l&6» &4Bor&fder &6«",
		self::MESSAGE_PUSH_BACK_SUBTITLE => "&eYou can not leave the &cborder&e!",
		self::MESSAGE_PUSH_BACK => "&cYou can not leave the border!",
		self::MESSAGE_RESIZE_STARTED => "&eThe border is moving to &f{target_size} x {target_size}&e over &f{time}&e!",
		self::MESSAGE_RESIZE_FINISHED => "&eThe border is now &f{size} x {size}&e.",
	];

	/**
	 * @param string[] $messages
	 * @phpstan-param array<string, string> $messages
	 */
	private function __construct(
		public readonly string $prefix,
		public readonly int $defaultRadius,
		public readonly string $defaultWallBlock,
		public readonly string $defaultWallColor,
		public readonly bool $wallEnabled,
		public readonly float $wallViewDistance,
		public readonly int $wallWidth,
		public readonly int $wallHeight,
		public readonly bool $wallOnlyReplaceAir,
		public readonly PushBackMode $pushBackMode,
		public readonly float $knockbackStrength,
		public readonly float $teleportDistance,
		public readonly NotificationType $notificationType,
		public readonly int $notificationCooldownTicks,
		public readonly bool $soundEnabled,
		public readonly string $soundName,
		public readonly float $soundVolume,
		public readonly float $soundPitch,
		public readonly bool $autoRegisterResourcePack,
		public readonly int $checkIntervalTicks,
		public readonly int $autosaveIntervalTicks,
		private readonly array $messages
	){}

	/**
	 * @param mixed[] $data the parsed contents of config.yml
	 */
	public static function fromArray(array $data, \Logger $logger) : self{
		$config = new ConfigReader($data, $logger);

		$wallBlock = $config->getString("defaults.wall-block", WallBlockParser::DEFAULT_BLOCK);
		$wallColor = WallBlockParser::normalizeColor($config->getString("defaults.wall-color", WallBlockParser::DEFAULT_COLOR));
		try{
			WallBlockParser::parse($wallBlock, $wallColor);
		}catch(\InvalidArgumentException $e){
			$logger->warning("config.yml: \"defaults.wall-block\"/\"defaults.wall-color\" is invalid (" . $e->getMessage() . "). Using red stained_glass instead.");
			$wallBlock = WallBlockParser::DEFAULT_BLOCK;
			$wallColor = WallBlockParser::DEFAULT_COLOR;
		}

		$pushBackModeName = $config->getString("push-back.mode", PushBackMode::KNOCKBACK->value);
		$pushBackMode = PushBackMode::fromConfig($pushBackModeName);
		if($pushBackMode === null){
			$logger->warning("config.yml: \"push-back.mode\" must be knockback or teleport, got \"$pushBackModeName\". Using knockback instead.");
			$pushBackMode = PushBackMode::KNOCKBACK;
		}

		$notificationTypeName = $config->getString("notification.type", NotificationType::TITLE->value);
		$notificationType = NotificationType::fromConfig($notificationTypeName);
		if($notificationType === null){
			$logger->warning("config.yml: \"notification.type\" must be title, actionbar, popup, tip, chat, toast or none, got \"$notificationTypeName\". Using title instead.");
			$notificationType = NotificationType::TITLE;
		}

		$messages = [];
		foreach(self::DEFAULT_MESSAGES as $key => $default){
			$messages[$key] = TextFormat::colorize($config->getString("messages.$key", $default));
		}

		return new self(
			prefix: TextFormat::colorize($config->getString("prefix", "&l&6[&cBor&fder&6]&r &7»&r ")),
			defaultRadius: $config->getInt("defaults.radius", 50, Border::MIN_RADIUS, Border::MAX_RADIUS),
			defaultWallBlock: $wallBlock,
			defaultWallColor: $wallColor,
			wallEnabled: $config->getBool("wall.enabled", true),
			wallViewDistance: $config->getFloat("wall.view-distance", 5.0, 1.0, 32.0),
			wallWidth: $config->getInt("wall.width", 4, 0, 16),
			wallHeight: $config->getInt("wall.height", 3, 0, 16),
			wallOnlyReplaceAir: $config->getBool("wall.only-replace-air", true),
			pushBackMode: $pushBackMode,
			knockbackStrength: $config->getFloat("push-back.knockback-strength", 0.6, 0.1, self::MAX_KNOCKBACK_STRENGTH),
			teleportDistance: $config->getFloat("push-back.teleport-distance", 2.0, 0.5, 16.0),
			notificationType: $notificationType,
			notificationCooldownTicks: (int) ($config->getFloat("notification.cooldown", 2.0, 0.0, 60.0) * 20),
			soundEnabled: $config->getBool("sound.enabled", true),
			soundName: $config->getString("sound.name", "random.border"),
			soundVolume: $config->getFloat("sound.volume", 1.0, 0.0, 10.0),
			soundPitch: $config->getFloat("sound.pitch", 1.0, 0.0, 2.0),
			autoRegisterResourcePack: $config->getBool("resource-pack.auto-register", true),
			checkIntervalTicks: $config->getInt("performance.check-interval", 10, 1, 200),
			autosaveIntervalTicks: $config->getInt("performance.autosave-interval", 60, 10, 3600) * 20,
			messages: $messages
		);
	}

	/**
	 * Returns a configured player-facing message with its placeholders filled in, or "" if the message is turned off.
	 *
	 * @param string[] $placeholders
	 * @phpstan-param array<string, string|int|float> $placeholders
	 */
	public function getMessage(string $key, array $placeholders = []) : string{
		$message = $this->messages[$key] ?? "";
		if($message === "" || $placeholders === []){
			return $message;
		}
		$replacements = [];
		foreach($placeholders as $name => $value){
			$replacements["{" . $name . "}"] = (string) $value;
		}
		return strtr($message, $replacements);
	}
}
