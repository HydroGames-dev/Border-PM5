<?php

declare(strict_types=1);

namespace Britt\Config;

use Britt\Border\Border;
use Britt\Border\WallBlockParser;
use pocketmine\utils\Config;
use function copy;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function max;
use function min;
use function preg_replace;
use function rename;
use function trim;
use function var_export;

/**
 * Upgrades config.yml files written by older versions of Border-PM5.
 */
final class ConfigMigrator{

	/** Settings only found in the config.yml of Border-PM5 0.0.x. */
	private const LEGACY_KEYS = ["border-size", "world-foldername", "border-blockName", "border-blockData", "teleport-radius"];

	/**
	 * @param string $dataFolder        the plugin's data folder, ending with a slash
	 * @param string $defaultConfigPath the bundled config.yml
	 */
	public function __construct(
		private readonly string $dataFolder,
		private readonly string $defaultConfigPath,
		private readonly \Logger $logger
	){}

	/**
	 * Must be called before the plugin reads its config.
	 *
	 * @return Border|null the border defined by a 0.0.x config.yml, which should be imported into borders.yml
	 */
	public function migrate() : ?Border{
		$path = $this->dataFolder . "config.yml";
		if(!file_exists($path)){
			return null;
		}
		$data = (new Config($path, Config::YAML))->getAll();
		$version = $data["config-version"] ?? null;
		if(is_numeric($version) && (int) $version >= Settings::CONFIG_VERSION){
			return null;
		}
		$isLegacy = false;
		foreach(self::LEGACY_KEYS as $key){
			if(isset($data[$key])){
				$isLegacy = true;
				break;
			}
		}
		if(!$isLegacy){
			//not a 0.0.x config (for example config-version was removed), so missing settings just use their defaults
			return null;
		}

		//0.0.x config: border-size, world-foldername, border-blockName, border-blockData, teleport-radius
		$backupName = "config.v1.yml";
		rename($path, $this->dataFolder . $backupName);
		copy($this->defaultConfigPath, $path);

		$teleportRadius = $data["teleport-radius"] ?? null;
		if(is_int($teleportRadius) || is_float($teleportRadius)){
			$teleportDistance = max(0.5, min(16.0, (float) $teleportRadius));
			$contents = file_get_contents($path);
			if($contents !== false){
				$contents = preg_replace('/^(\s*teleport-distance:\s*)[0-9.]+/m', '${1}' . var_export($teleportDistance, true), $contents, 1);
				if($contents !== null){
					file_put_contents($path, $contents);
				}
			}
		}

		$worldName = $data["world-foldername"] ?? null;
		$worldName = is_string($worldName) && trim($worldName) !== "" ? trim($worldName) : "world";
		$radius = $data["border-size"] ?? null;
		$radius = is_int($radius) ? max(Border::MIN_RADIUS, min(Border::MAX_RADIUS, $radius)) : 50;
		$blockName = $data["border-blockName"] ?? null;
		$blockName = is_string($blockName) && trim($blockName) !== "" ? trim($blockName) : WallBlockParser::DEFAULT_BLOCK;
		$blockColor = $data["border-blockData"] ?? null;
		$blockColor = is_string($blockColor) && WallBlockParser::isValidColor($blockColor) ? WallBlockParser::normalizeColor($blockColor) : WallBlockParser::NO_COLOR;

		$this->logger->notice("Upgraded config.yml from Border-PM5 0.0.x. Your old settings were saved as $backupName.");

		//0.0.x always enforced the border around X=0 Z=0, so keep it there to avoid moving existing play areas
		return new Border($worldName, 0, 0, $radius, true, $blockName, $blockColor);
	}
}
