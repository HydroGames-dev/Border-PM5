<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;
use Britt\Forms\BlockSettingsForm;

final class BorderCreateForm implements Form{

    public function __construct(private Main $plugin, private Player $player){}

	public function jsonSerialize() : array{
        return [
            "type" => "custom_form",
            "title" => "§l§4Bor§cder §gCreation",
            "content" => [
                [
                    "type" => "input",
                    "text" => "§3Border Size:",
                    "default" => "50"
                ],
				[
                    "type" => "input",
                    "text" => "§3Border Teleport Point§8:§r",
                    "default" => "2.0"
                ],
                [
                    "type" => "toggle",
                    "text" => "§3Enable Particle System§r",
                    "default" => false
                ]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        if($data === null){
            return;
        }
        if($data[0] <= 2000){
			$size = (int) $data[0] ?? 50;
		}else{
			$size = (int) 1000;
		}
        if($data[1] <= 16.0){
			$teleportRadius = (float) $data[1] ?? 2.0;
		}else{
			$teleportRadius = 2.0;
		}
        $worldName = $player->getWorld()->getFolderName();
        $particleSystem = (bool) $data[2];
        if($particleSystem){
            $this->plugin->initializeWorld($worldName, [
                "world_name" => $worldName,
                "border_size" => $size,
                "border_blockName" => null,
                "border_blockData" => null,
                "teleport_radius" => $teleportRadius,
                "particle_system" => true
            ]);
            $player->sendMessage(Main::PREFIX."Created a particle border for the world: ".$worldName);
        }else{
            $player->sendForm(new BlockSettingsForm($this->plugin, $player, $size, $worldName, $teleportRadius));
        }
	}
}