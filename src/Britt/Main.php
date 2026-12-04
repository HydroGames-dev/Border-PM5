<?php

declare(strict_types=1);

namespace Britt;

use Britt\Border\BorderGuard;
use Britt\Border\BorderManager;
use Britt\Command\BorderCommand;
use Britt\Config\ConfigMigrator;
use Britt\Config\Settings;
use Britt\Listener\EventListener;
use Britt\Task\BorderTickTask;
use Britt\Util\Format;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\resourcepacks\ZippedResourcePack;
use pocketmine\utils\ConfigLoadException;
use function count;
use function is_int;

final class Main extends PluginBase{

	/** Use /border to view borders. */
	public const PERMISSION_VIEW = "border.view";
	/** Use /border to create, change and delete borders. */
	public const PERMISSION_ADMIN = "border.admin";
	/** Not stopped by borders and doesn't see the wall. */
	public const PERMISSION_BYPASS = "border.bypass";

	private const RESOURCE_PACK = "BorderSound.zip";

	private static ?self $instance = null;

	private Settings $settings;
	private BorderManager $borderManager;
	private BorderGuard $borderGuard;

	/**
	 * @throws \LogicException if the plugin isn't enabled
	 */
	public static function getInstance() : self{
		return self::$instance ?? throw new \LogicException("Border-PM5 is not enabled");
	}

	protected function onEnable() : void{
		try{
			$legacyBorder = (new ConfigMigrator($this->getDataFolder(), $this->getResourcePath("config.yml"), $this->getLogger()))->migrate();
			$this->saveDefaultConfig();
			$this->loadSettings();

			$this->borderManager = new BorderManager($this, $this->getDataFolder() . "borders.yml");
			$hadBordersFile = $this->borderManager->load();
		}catch(ConfigLoadException $e){
			//don't touch the files, so the admin's settings aren't lost
			$this->getLogger()->error($e->getMessage());
			$this->getLogger()->error("Border-PM5 has been disabled. Fix the file above (a YAML validator helps) and restart the server.");
			throw new DisablePluginException();
		}
		if($legacyBorder !== null && !$this->borderManager->hasBorder($legacyBorder->getWorldName())){
			$this->borderManager->addBorder($legacyBorder);
			$this->borderManager->save();
			$this->getLogger()->notice("Imported your existing border for world \"" . $legacyBorder->getWorldName() . "\" into borders.yml.");
		}elseif(!$hadBordersFile){
			$world = $this->getServer()->getWorldManager()->getDefaultWorld();
			if($world !== null){
				$border = $this->borderManager->createBorder($world);
				$this->getLogger()->notice("Created a " . Format::size($border) . " border around the spawn of \"" . $world->getFolderName() . "\". Use /border in-game to change it.");
			}
			$this->borderManager->save();
		}

		$this->borderGuard = new BorderGuard($this);
		$this->getServer()->getPluginManager()->registerEvents(new EventListener($this->borderGuard), $this);
		$this->getServer()->getCommandMap()->register("border", new BorderCommand($this));
		$this->getScheduler()->scheduleRepeatingTask(new BorderTickTask($this), 1);

		if($this->settings->autoRegisterResourcePack){
			$this->registerResourcePack();
		}

		self::$instance = $this;

		$borders = $this->borderManager->getBorders();
		$this->getLogger()->info("Loaded " . count($borders) . " border" . (count($borders) === 1 ? "" : "s") . ":");
		foreach($borders as $border){
			$this->getLogger()->info(
				"- " . $border->getWorldName() . ": " . Format::size($border) .
				" centred on X " . $border->getCenterX() . ", Z " . $border->getCenterZ() .
				($border->isEnabled() ? "" : " (disabled)")
			);
		}
	}

	protected function onDisable() : void{
		if(isset($this->borderGuard)){
			$this->borderGuard->releaseAll();
		}
		if(isset($this->borderManager)){
			$this->borderManager->saveIfDirty();
		}
		self::$instance = null;
	}

	private function loadSettings() : void{
		$data = $this->getConfig()->getAll();
		$version = $data["config-version"] ?? null;
		if(is_int($version) && $version > Settings::CONFIG_VERSION){
			$this->getLogger()->warning("config.yml was made for a newer version of Border-PM5. Some settings may be ignored.");
		}
		$this->settings = Settings::fromArray($data, $this->getLogger());
	}

	/**
	 * Reloads config.yml and borders.yml from disk.
	 *
	 * @throws ConfigLoadException if a file isn't valid YAML; the settings and borders from that file are kept
	 */
	public function reload() : void{
		try{
			$this->reloadConfig();
			$this->loadSettings();
			$this->borderManager->reload();
		}finally{
			$this->borderGuard->refreshAll();
		}
	}

	private function registerResourcePack() : void{
		$path = $this->getDataFolder() . self::RESOURCE_PACK;
		if(!$this->saveResource(self::RESOURCE_PACK, true)){
			$this->getLogger()->warning("The bundled " . self::RESOURCE_PACK . " is missing, so the custom border sound is unavailable.");
			return;
		}
		try{
			$pack = new ZippedResourcePack($path);
		}catch(ResourcePackException $e){
			$this->getLogger()->warning("Could not load " . self::RESOURCE_PACK . ": " . $e->getMessage());
			return;
		}
		$packManager = $this->getServer()->getResourcePackManager();
		if($packManager->getPackById($pack->getPackId()) !== null){
			return; //already installed in resource_packs/
		}
		$stack = $packManager->getResourceStack();
		$stack[] = $pack;
		$packManager->setResourceStack($stack);
		$this->getLogger()->debug("Registered the " . $pack->getPackName() . " resource pack");
	}

	public function getSettings() : Settings{
		return $this->settings;
	}

	public function getBorderManager() : BorderManager{
		return $this->borderManager;
	}

	/**
	 * @internal
	 */
	public function getBorderGuard() : BorderGuard{
		return $this->borderGuard;
	}
}
