<?php

declare(strict_types=1);

namespace Britt\Config;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Border\WallBlockParser;
use Britt\Lang\Lang;
use pocketmine\utils\TextFormat;
use function array_unique;
use function array_values;
use function implode;
use function in_array;
use function rsort;
use function strtolower;
use function trim;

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
	/** The "effect" value that uses the glowing particles from the bundled resource pack. */
	public const PARTICLE_EFFECT_AUTO = "auto";
	public const BOSS_BAR_COLORS = ["pink", "blue", "red", "green", "yellow", "purple", "white"];

	/**
	 * @param int[] $scheduleWarnings seconds before a scheduled shrink when players are warned, highest first
	 * @phpstan-param list<int> $scheduleWarnings
	 */
	private function __construct(
		public readonly string $prefix,
		public readonly string $language,
		public readonly bool $playerLanguage,
		public readonly int $defaultRadius,
		public readonly string $defaultWallBlock,
		public readonly string $defaultWallColor,
		public readonly BorderShape $defaultShape,
		public readonly WallStyle $wallStyle,
		public readonly float $wallViewDistance,
		public readonly int $wallWidth,
		public readonly int $wallHeight,
		public readonly bool $wallOnlyReplaceAir,
		public readonly string $particleEffect,
		public readonly int $particleIntervalTicks,
		public readonly PushBackMode $pushBackMode,
		public readonly float $knockbackStrength,
		public readonly float $teleportDistance,
		public readonly OutsideMode $outsideMode,
		public readonly float $damageBuffer,
		public readonly float $damagePerBlock,
		public readonly float $minDamage,
		public readonly bool $protectBuilding,
		public readonly bool $protectTeleports,
		public readonly NotificationType $notificationType,
		public readonly int $notificationCooldownTicks,
		public readonly bool $soundEnabled,
		public readonly string $soundName,
		public readonly float $soundVolume,
		public readonly float $soundPitch,
		public readonly bool $bossBarEnabled,
		public readonly BossBarMode $bossBarMode,
		public readonly string $bossBarColor,
		public readonly bool $distanceWarningEnabled,
		public readonly float $distanceWarningDistance,
		public readonly NotificationType $distanceWarningType,
		public readonly array $scheduleWarnings,
		public readonly int $pregenChunksAtOnce,
		public readonly int $pregenMargin,
		public readonly bool $autoRegisterResourcePack,
		public readonly int $checkIntervalTicks,
		public readonly int $autosaveIntervalTicks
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

		$shapeName = $config->getString("defaults.shape", BorderShape::SQUARE->value);
		$shape = BorderShape::fromName($shapeName);
		if($shape === null){
			$logger->warning("config.yml: \"defaults.shape\" must be square or circle, got \"$shapeName\". Using square instead.");
			$shape = BorderShape::SQUARE;
		}

		$styleName = $config->getString("wall.style", WallStyle::BOTH->value);
		$wallStyle = WallStyle::fromConfig($styleName);
		if($wallStyle === null){
			$logger->warning("config.yml: \"wall.style\" must be blocks, particles, both or none, got \"$styleName\". Using both instead.");
			$wallStyle = WallStyle::BOTH;
		}

		$particleEffect = trim($config->getString("wall.particles.effect", self::PARTICLE_EFFECT_AUTO));
		if($particleEffect === ""){
			$particleEffect = self::PARTICLE_EFFECT_AUTO;
		}

		$pushBackModeName = $config->getString("push-back.mode", PushBackMode::KNOCKBACK->value);
		$pushBackMode = PushBackMode::fromConfig($pushBackModeName);
		if($pushBackMode === null){
			$logger->warning("config.yml: \"push-back.mode\" must be knockback or teleport, got \"$pushBackModeName\". Using knockback instead.");
			$pushBackMode = PushBackMode::KNOCKBACK;
		}

		$outsideModeName = $config->getString("outside.mode", OutsideMode::TELEPORT->value);
		$outsideMode = OutsideMode::fromConfig($outsideModeName);
		if($outsideMode === null){
			$logger->warning("config.yml: \"outside.mode\" must be teleport or damage, got \"$outsideModeName\". Using teleport instead.");
			$outsideMode = OutsideMode::TELEPORT;
		}

		$notificationTypeName = $config->getString("notification.type", NotificationType::TITLE->value);
		$notificationType = NotificationType::fromConfig($notificationTypeName);
		if($notificationType === null){
			$logger->warning("config.yml: \"notification.type\" must be title, actionbar, popup, tip, chat, toast or none, got \"$notificationTypeName\". Using title instead.");
			$notificationType = NotificationType::TITLE;
		}

		$bossBarModeName = $config->getString("boss-bar.show", BossBarMode::ACTIVE->value);
		$bossBarMode = BossBarMode::fromConfig($bossBarModeName);
		if($bossBarMode === null){
			$logger->warning("config.yml: \"boss-bar.show\" must be always or active, got \"$bossBarModeName\". Using active instead.");
			$bossBarMode = BossBarMode::ACTIVE;
		}
		$bossBarColor = strtolower(trim($config->getString("boss-bar.color", "red")));
		if(!in_array($bossBarColor, self::BOSS_BAR_COLORS, true)){
			$logger->warning("config.yml: \"boss-bar.color\" must be one of " . implode(", ", self::BOSS_BAR_COLORS) . ", got \"$bossBarColor\". Using red instead.");
			$bossBarColor = "red";
		}

		$distanceTypeName = $config->getString("distance-warning.type", NotificationType::ACTIONBAR->value);
		$distanceType = NotificationType::fromConfig($distanceTypeName);
		if(!in_array($distanceType, [NotificationType::ACTIONBAR, NotificationType::TIP, NotificationType::POPUP], true)){
			$logger->warning("config.yml: \"distance-warning.type\" must be actionbar, tip or popup, got \"$distanceTypeName\". Using actionbar instead.");
			$distanceType = NotificationType::ACTIONBAR;
		}

		$warnings = array_values(array_unique($config->getIntList("schedule.warnings", [300, 60, 30, 10, 5, 4, 3, 2, 1], 1, 86400)));
		rsort($warnings);

		return new self(
			prefix: TextFormat::colorize($config->getString("prefix", "&l&6[&cBor&fder&6]&r &7»&r ")),
			language: $config->getString("language", Lang::FALLBACK),
			playerLanguage: $config->getBool("player-language", true),
			defaultRadius: $config->getInt("defaults.radius", 50, Border::MIN_RADIUS, Border::MAX_RADIUS),
			defaultWallBlock: $wallBlock,
			defaultWallColor: $wallColor,
			defaultShape: $shape,
			wallStyle: $wallStyle,
			wallViewDistance: $config->getFloat("wall.view-distance", 5.0, 1.0, 32.0),
			wallWidth: $config->getInt("wall.width", 4, 0, 16),
			wallHeight: $config->getInt("wall.height", 3, 0, 16),
			wallOnlyReplaceAir: $config->getBool("wall.only-replace-air", true),
			particleEffect: $particleEffect,
			particleIntervalTicks: $config->getInt("wall.particles.interval", 10, 5, 40),
			pushBackMode: $pushBackMode,
			knockbackStrength: $config->getFloat("push-back.knockback-strength", 0.6, 0.1, self::MAX_KNOCKBACK_STRENGTH),
			teleportDistance: $config->getFloat("push-back.teleport-distance", 2.0, 0.5, 16.0),
			outsideMode: $outsideMode,
			damageBuffer: $config->getFloat("outside.damage-buffer", 5.0, 0.0, 100.0),
			damagePerBlock: $config->getFloat("outside.damage-per-block", 0.2, 0.0, 20.0),
			minDamage: $config->getFloat("outside.min-damage", 1.0, 0.0, 20.0),
			protectBuilding: $config->getBool("protection.block-building", true),
			protectTeleports: $config->getBool("protection.block-teleports", true),
			notificationType: $notificationType,
			notificationCooldownTicks: (int) ($config->getFloat("notification.cooldown", 2.0, 0.0, 60.0) * 20),
			soundEnabled: $config->getBool("sound.enabled", true),
			soundName: $config->getString("sound.name", "random.border"),
			soundVolume: $config->getFloat("sound.volume", 1.0, 0.0, 10.0),
			soundPitch: $config->getFloat("sound.pitch", 1.0, 0.0, 2.0),
			bossBarEnabled: $config->getBool("boss-bar.enabled", true),
			bossBarMode: $bossBarMode,
			bossBarColor: $bossBarColor,
			distanceWarningEnabled: $config->getBool("distance-warning.enabled", true),
			distanceWarningDistance: $config->getFloat("distance-warning.distance", 10.0, 1.0, 100.0),
			distanceWarningType: $distanceType,
			scheduleWarnings: $warnings,
			pregenChunksAtOnce: $config->getInt("pregen.chunks-at-once", 8, 1, 64),
			pregenMargin: $config->getInt("pregen.margin", 32, 0, 512),
			autoRegisterResourcePack: $config->getBool("resource-pack.auto-register", true),
			checkIntervalTicks: $config->getInt("performance.check-interval", 10, 1, 200),
			autosaveIntervalTicks: $config->getInt("performance.autosave-interval", 60, 10, 3600) * 20
		);
	}
}
