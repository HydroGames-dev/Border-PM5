<?php

declare(strict_types=1);

namespace Britt;

use pocketmine\plugin\PluginBase;
use pocketmine\event\Listener;
use Britt\Manager;
use Britt\PluginUtils;
use Britt\Commands\BorderSettingsCommand;
use Britt\Commands\BorderViewCommand;
use Throwable;

class Main extends PluginBase implements Listener{

    public const PREFIX = "§l§g[§r§l§cBor§fder§r§g§l]§r §d> §a";
    public static $instance;
    public Manager $manager;
    public PluginUtils $pluginUtils;
    private $commands;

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
        
        $this->saveDefaultConfig();
        $this->saveResource("config.yml");
        try{
            $this->manager = new Manager($this);
            $this->getServer()->getPluginManager()->registerEvents($this, $this);
            $this->getServer()->getPluginManager()->registerEvents($this->manager, $this);
            $this->getServer()->getLogger()->info(self::PREFIX."Loaded Border Manager");
        }catch(Throwable $e){
            $this->getServer()->getLogger()->error(self::PREFIX."Failed to load Border Manager!");
            $this->getServer()->getLogger()->error(self::PREFIX."Error: ".$e->getMessage());
        }
        try{
            $this->pluginUtils = new PluginUtils($this);
            $this->getServer()->getLogger()->info(self::PREFIX."Loaded PluginUtils");
        }catch(Throwable $e){
            $this->getServer()->getLogger()->error(self::PREFIX."Failed to load PluginUtils!");
            $this->getServer()->getLogger()->error(self::PREFIX."Error: ".$e->getMessage());
        }
        try{
            $this->commands = [new BorderSettingsCommand($this), new BorderViewCommand($this)];
            $this->registerCommands();
            $this->getServer()->getLogger()->info(self::PREFIX."Loaded Commands");
        }catch(Throwable $e){
            $this->getServer()->getLogger()->error(self::PREFIX."Failed to load Commands!");
            $this->getServer()->getLogger()->error(self::PREFIX."Error: ".$e->getMessage());
        }
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
        $this->getServer()->getLogger()->info(self::PREFIX."Border Plugin has been Enabled!");
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
        $this->getServer()->getLogger()->info(self::PREFIX."Border Settings:-");
        $this->getServer()->getLogger()->info(self::PREFIX."Size: {$this->getManager()->getBorderSize()}");
        $this->getServer()->getLogger()->info(self::PREFIX."Center XYZ:-");
        $this->getServer()->getLogger()->info(self::PREFIX."X: {$this->getManager()->getBorderX()}");
        $this->getServer()->getLogger()->info(self::PREFIX."Y: {$this->getManager()->getBorderY()}");
        $this->getServer()->getLogger()->info(self::PREFIX."Z: {$this->getManager()->getBorderZ()}");
        $this->getServer()->getLogger()->info(self::PREFIX."World Name: {$this->getManager()->getBorderWorld()->getFolderName()}");
        $this->getServer()->getLogger()->info(self::PREFIX."Block Name: {$this->getUtils()->getBorderBlockName()}");
        $this->getServer()->getLogger()->info(self::PREFIX."Block has BlockData: {$this->getUtils()->hasBorderBlockData()}");
        $this->getServer()->getLogger()->info(self::PREFIX."-----------------------");
    }

    public function registerCommands(){
        if(count($this->commands) === 0) return;
        foreach($this->commands as $command) {
            $this->getServer()->getCommandMap()->register("border", $command);
        }
    }

    public function getManager(): ?Manager{
        return $this->manager;
    }

    public function getUtils(): ?PluginUtils{
        return $this->pluginUtils;
    }
}