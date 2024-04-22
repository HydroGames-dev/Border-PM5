<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;

final class BorderEditForm implements Form{

    public function __construct(private Main $plugin, private Player $player){}

	public function jsonSerialize() : array{
		$colors = [
			"none",
			"red",
			"white",
			"orange",
			"magenta",
			"light_blue",
			"yellow",
			"lime",
			"pink",
			"gray",
			"cyan",
			"purple",
			"light_gray",
			"blue",
			"brown",
			"green",
			"black"
		];
        return [
            "type" => "custom_form",
            "title" => "§l§4Bor§cder §gSettings Editor",
            "content" => [
				[
                    "type" => "input",
                    "text" => "§3Border Size:",
                    "default" => "50"
                ],
				[
					"type" => "input",
					"text" => "§3Border Block Name§8:§r",
					"default" => "stained_hardened_glass"
				],
				[
					"type" => "dropdown",
					"text" => "§3Border BlockData Color§8:§r",
					"options" => $colors,
					"default" => 1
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
		if($data[3] <= 16.0){
			$teleportRadius = (int) $data[3] ?? 2.0;
		}else{
			$teleportRadius = 2.0;
		}
		$bool = (bool) $data[4];
        $worldName = $player->getWorld()->getFolderName();
		$blockName = (string) $data[1] ?? "stained_hardened_glass";
		$blockColor = $this->fetchColorByInt($data[2]) ?? "red";
		$this->plugin->initializeWorld($worldName, [
			"world_name" => $worldName,
            "border_size" => $size,
            "border_blockName" => $blockName,
            "border_blockData" => $blockColor,
            "teleport_radius" => $teleportRadius,
            "particle_system" => $bool
        ]);
		$this->plugin->getWorldManager($worldName)->updateBorder($size);
        $player->sendMessage(Main::PREFIX."§aUpdated Border Settings for world: {$worldName}");
	}

	public function fetchColorByInt(int $num): ?string{
		switch($num){
			case 0:
				return "none";
			case 1:
				return "red";
			case 2:
				return "white";
			case 3:
				return "orange";
			case 4:
				return "magenta";
			case 5:
				return "light_blue";
			case 6:
				return "yellow";
			case 7:
				return "lime";
			case 8:
				return "pink";
			case 9:
				return "gray";
			case 10:
				return "light_gray";
			case 11:
				return "cyan";
			case 12:
				return "purple";
			case 13:
				return "blue";
			case 14:
				return "brown";
			case 15:
				return "green";
			case 16:
				return "black";
			default:
				return null;
		}
	}
}