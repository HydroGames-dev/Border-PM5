<?php

declare(strict_types=1);

namespace Britt;

use Britt\Border\BorderGuard;
use Britt\Border\BorderHud;
use Britt\Border\BorderManager;
use Britt\Command\BorderCommand;
use Britt\Config\ConfigMigrator;
use Britt\Config\Settings;
use Britt\Lang\Lang;
use Britt\Listener\EventListener;
use Britt\Pregen\Pregenerator;
use Britt\Task\BorderTickTask;
use Britt\Util\Format;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ResourcePackException;
use pocketmine\resourcepacks\ZippedResourcePack;
use pocketmine\utils\ConfigLoadException;
use function count;
use function file_exists;
use function is_int;
use function strtolower;
use function unlink;
use function version_compare;

final class Main extends PluginBase{

	/** Use /border to view borders. */
	public const PERMISSION_VIEW = "border.view";
	/** Use /border to create, change and delete borders. */
	public const PERMISSION_ADMIN = "border.admin";
	/** Not stopped by any border and doesn't see the walls. border.bypass.<world> does the same for one world. */
	public const PERMISSION_BYPASS = "border.bypass";

	/** Border sound and glowing particles. */
	private const RESOURCE_PACK = "BorderPack.zip";
	/** The pack's name before 1.0.0, removed from the data folder. */
	private const OLD_RESOURCE_PACK = "BorderSound.zip";
	private const LANG_FOLDER = "lang/";

	private static ?self $instance = null;

	private Settings $settings;
	private Lang $lang;
	private BorderManager $borderManager;
	private BorderGuard $borderGuard;
	private BorderHud $borderHud;
	private Pregenerator $pregenerator;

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
			$this->saveResource(self::LANG_FOLDER . Lang::FALLBACK . ".yml");
			$this->settings = $this->readSettings();
			$this->lang = $this->readLang($this->settings);

			$this->borderManager = new BorderManager($this, $this->getDataFolder() . "borders.yml");
			$hadBordersFile = $this->borderManager->load();
		}catch(ConfigLoadException $e){
			//don't touch the files, so the admin's settings aren't lost
			$this->getLogger()->error($e->getMessage());
			$this->getLogger()->error("Border-PM5 has been disabled. Fix the file (a YAML validator helps) and restart the server.");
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
				$this->getLogger()->notice("Created a " . Format::size($border, $this->lang, null) . " border around the spawn of \"" . $world->getFolderName() . "\". Use /border in-game to change it.");
			}
			$this->borderManager->save();
		}

		$this->borderGuard = new BorderGuard($this);
		$this->borderHud = new BorderHud($this);
		$this->pregenerator = new Pregenerator($this);
		$this->getServer()->getPluginManager()->registerEvents(new EventListener($this), $this);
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
				"- " . $border->getWorldName() . ": " . Format::size($border, $this->lang, null) .
				" centred on X " . $border->getCenterX() . ", Z " . $border->getCenterZ() .
				($border->isEnabled() ? "" : " (disabled)")
			);
		}
	}

	protected function onDisable() : void{
		if(isset($this->pregenerator)){
			$this->pregenerator->stopAll();
		}
		if(isset($this->borderHud)){
			$this->borderHud->hideAll();
		}
		if(isset($this->borderGuard)){
			$this->borderGuard->releaseAll();
		}
		if(isset($this->borderManager)){
			$this->borderManager->saveIfDirty();
		}
		self::$instance = null;
	}

	private function readSettings() : Settings{
		$data = $this->getConfig()->getAll();
		$version = $data["config-version"] ?? null;
		if(is_int($version) && $version > Settings::CONFIG_VERSION){
			$this->getLogger()->warning("config.yml was made for a newer version of Border-PM5. Some settings may be ignored.");
		}
		return Settings::fromArray($data, $this->getLogger());
	}

	/**
	 * @throws ConfigLoadException
	 */
	private function readLang(Settings $settings) : Lang{
		return Lang::load(
			$this->getDataFolder() . self::LANG_FOLDER,
			$this->getResourcePath(self::LANG_FOLDER . Lang::FALLBACK . ".yml"),
			$settings->language,
			$settings->playerLanguage,
			$this->getLogger()
		);
	}

	/**
	 * Reloads config.yml, the language files and borders.yml from disk.
	 *
	 * @throws ConfigLoadException if a file isn't valid YAML; the settings, messages and borders from before are kept
	 */
	public function reload() : void{
		try{
			$this->reloadConfig();
			$settings = $this->readSettings();
			$lang = $this->readLang($settings);
			$this->borderManager->reload();
			$this->settings = $settings;
			$this->lang = $lang;
		}finally{
			$this->borderGuard->refreshAll();
		}
	}

	private function registerResourcePack() : void{
		$oldPack = $this->getDataFolder() . self::OLD_RESOURCE_PACK;
		if(file_exists($oldPack)){
			@unlink($oldPack); //written by older versions of the plugin, replaced by BorderPack.zip
		}

		$path = $this->getDataFolder() . self::RESOURCE_PACK;
		if(!$this->saveResource(self::RESOURCE_PACK, true)){
			$this->getLogger()->warning("The bundled " . self::RESOURCE_PACK . " is missing, so the border sound and glowing particles are unavailable.");
			return;
		}
		try{
			$pack = new ZippedResourcePack($path);
		}catch(ResourcePackException $e){
			$this->getLogger()->warning("Could not load " . self::RESOURCE_PACK . ": " . $e->getMessage());
			return;
		}
		$packManager = $this->getServer()->getResourcePackManager();
		$stack = $packManager->getResourceStack();
		foreach($stack as $index => $installed){
			if(strtolower($installed->getPackId()) !== strtolower($pack->getPackId())){
				continue;
			}
			if(version_compare($installed->getPackVersion(), $pack->getPackVersion(), ">=")){
				return; //the same or a newer version is installed in resource_packs/
			}
			//an older copy (such as BorderSound.zip) is installed: use this one instead, which has the particles
			$stack[$index] = $pack;
			$packManager->setResourceStack($stack);
			$this->getLogger()->notice("Replaced the old " . $installed->getPackName() . " resource pack in resource_packs/ with version " . $pack->getPackVersion() . ". You can delete the old file.");
			return;
		}
		$stack[] = $pack;
		$packManager->setResourceStack($stack);
		$this->getLogger()->debug("Registered the " . $pack->getPackName() . " resource pack");
	}

	public function getSettings() : Settings{
		return $this->settings;
	}

	/**
	 * The player-facing messages, from the lang folder.
	 */
	public function getLang() : Lang{
		return $this->lang;
	}

	public function getBorderManager() : BorderManager{
		return $this->borderManager;
	}

	public function getPregenerator() : Pregenerator{
		return $this->pregenerator;
	}

	/**
	 * @internal
	 */
	public function getBorderHud() : BorderHud{
		return $this->borderHud;
	}

	/**
	 * @internal
	 */
	public function getBorderGuard() : BorderGuard{
		return $this->borderGuard;
	}
}
