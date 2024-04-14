<?php

namespace Britt\Commands;

use Britt\Main;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use Britt\Forms\BorderSettingsForm;

class BorderSettingsCommand extends Command {

    private $plugin;
    private $server;

    public function __construct(Main $plugin) {
        parent::__construct("bordersettings", "edit border settings", "/bordersettings", ["bds"]);
        $this->setPermission("border.admin");
        $this->plugin = $plugin;
        $this->server = $this->plugin->getServer();
    }
    
    public function getPlugin(): Main{
        return $this->plugin;
    }
    
    public function getServer(){
        return $this->plugin->getServer();
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args): bool{
        if (!$sender instanceof Player) {
            $sender->sendMessage(Main::PREFIX."This command can only be used in-game.");
            return true;
        }
        $sender->sendForm(new BorderSettingsForm($this->plugin, $sender));
        return true;
    }
}