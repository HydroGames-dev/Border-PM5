<?php

declare(strict_types=1);

namespace Britt;

use pocketmine\plugin\PluginBase;
use pocketmine\event\Listener;
use pocketmine\utils\Config;
use pocketmine\event\HandlerListManager;
use Britt\Manager;
use Britt\PluginUtils;
use Britt\Commands\BorderCommand;
use Throwable;

class Main extends PluginBase implements Listener{

    public const PREFIX = "§l§g[§r§l§cBor§fder§r§g§l]§r §d> §a";
    public static $instance;
    public Manager $manager;
    public PluginUtils $pluginUtils;
    public Config $worldsConfig;
    public $worldManager = [];

    public function onLoad(): void{
        self::$instance = $this;
    }

    public static function getInstance(): self{
        return self::$instance;
    }

    public function onEnable(): void{
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
        $this->getServer()->getLogger()->info(self::PREFIX."Loading Border Plugin...");
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->saveResource("worlds.json");
        $this->worldsConfig  = new Config($this->getDataFolder() . "worlds.json", Config::JSON);
        try{
            $this->pluginUtils = new PluginUtils($this);
            $this->getServer()->getLogger()->info(self::PREFIX."Loaded PluginUtils");
        }catch(Throwable $e){
            $this->getServer()->getLogger()->error(self::PREFIX."Failed to load PluginUtils!");
            $this->getServer()->getLogger()->error(self::PREFIX."Error: ".$e->getMessage());
        }
        try{
            $this->getServer()->getCommandMap()->register("wbd", new BorderCommand($this));
            $this->getServer()->getLogger()->info(self::PREFIX."Loaded Commands");
        }catch(Throwable $e){
            $this->getServer()->getLogger()->error(self::PREFIX."Failed to load Commands!");
            $this->getServer()->getLogger()->error(self::PREFIX."Error: ".$e->getMessage());
        }
        $this->initializeWorlds();
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
        $this->getServer()->getLogger()->info(self::PREFIX."Border Plugin has been Enabled!");
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
    }

    public function initializeWorlds(): void{
        foreach($this->getData()->getAll() as $worldName => $worldSettings){
            $manager = $this->getWorldManager($worldName);
            if($manager === null || !$this->worldExist($worldName)){
                $this->initializeWorld($worldName, $worldSettings);
            }
        }
    }

    public function getUtils(): ?PluginUtils{
        return $this->pluginUtils;
    }

    public function getData(): ?Config{
        return $this->worldsConfig;
    }

    public function initializeWorld(string $worldName, array $settings): void{
        $this->worldManager[$worldName] = new Manager($this, $worldName, $settings);
        $this->getServer()->getPluginManager()->registerEvents($this->worldManager[$worldName], $this);
        $this->saveWorldSettings($worldName, $settings);
        $this->getServer()->getLogger()->info(self::PREFIX."Created a new Border on '{$worldName}' world.");
    }

    public function saveWorldSettings(string $worldName, array $settings): void{
        $json = $this->getData();
        $json->set($worldName, [
            "world_name" => $worldName,
            "border_size" => $settings["border_size"],
            "border_blockName" => $settings["border_blockName"],
            "border_blockData" => $settings["border_blockData"],
            "teleport_radius" => $settings["teleport_radius"],
            "particle_system" => $settings["particle_system"]
        ]);
        $json->save();
    }

    public function worldExist(string $worldName): bool{
        return $this->getData()->exists($worldName);
    }

    public function getWorldManager(string $worldName): ?Manager{
        return $this->worldManager[$worldName] ?? null;
    }

    public function removeWorldFromConfig(string $worldName): void{
        if(isset($this->worldManager[$worldName])){
            HandlerListManager::global()->unregisterAll($this->worldManager[$worldName]);
            unset($this->worldManager[$worldName]);
        }
        $json = $this->getData();
        $json->remove($worldName);
        $json->save();
        $this->getServer()->getLogger()->info(self::PREFIX."Removed '{$worldName}' world from the json list");
    }

    public function getWorldData(string $worldName): ?array{
        $settings = $this->getData()->get($worldName);
        if($settings === null){
            $this->getServer()->getLogger()->warning(self::PREFIX."Settings for world '{$worldName}' not found.");
            return null;
        }
        return $settings;
    }

    public function getAllWorlds(): array{
        return array_keys($this->getData()->getAll());
    }
}