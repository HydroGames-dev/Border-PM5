<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;

final class BorderRemoveForm implements Form{

    public function __construct(private Main $plugin, private Player $player){}

	public function jsonSerialize() : array{
        return [
            "type" => "custom_form",
            "title" => "§l§4Bor§cder §gRemoval",
            "content" => [
                [
                    "type" => "dropdown",
                    "text" => "§3Border Worlds:",
                    "options" => $this->plugin->getAllWorlds()
                ]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        if($data === null){
            return;
        }
        $worldName = $this->plugin->getAllWorlds()[(int) $data[0]];
        $this->plugin->removeWorldFromConfig($worldName);
        $player->sendMessage(Main::PREFIX."Border removed for world: " . $worldName);
	}
}