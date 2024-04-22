<?php

namespace Britt\Commands;

use Britt\Main;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use Britt\Forms\BorderEditForm;
use Britt\Forms\BorderViewForm;
use Britt\Forms\BorderCreateForm;
use Britt\Forms\BorderRemoveForm;
use Britt\Forms\BorderShrinkForm;

class BorderCommand extends Command {

    private $plugin;
    private $server;

    public function __construct(Main $plugin) {
        parent::__construct("border", "manage border commands", "/border <view|edit|create|remove|shrink>", ["wb", "bd"]);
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
        if(empty($args)){
            $sender->sendMessage(Main::PREFIX . "Usage: /border <view|edit|create|remove|shrink>");
            return false;
        }
        $subcommand = strtolower(array_shift($args));
        switch($subcommand){
            case "view":
                $sender->sendForm(new BorderViewForm($this->plugin, $sender));
                break;
            case "edit":
                $sender->sendForm(new BorderEditForm($this->plugin, $sender));
                break;
            case "create":
                $sender->sendForm(new BorderCreateForm($this->plugin, $sender));
                break;
            case "remove":
                $sender->sendForm(new BorderRemoveForm($this->plugin, $sender));
                break;
            case "shrink":
                $sender->sendForm(new BorderShrinkForm($this->plugin, $sender));
                break;
            default:
                $sender->sendMessage(Main::PREFIX . "Unknown subcommand. Usage: /border <view|edit|create|remove|shrink>");
            break;
        }
        return true;
    }
}