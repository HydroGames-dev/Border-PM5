<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;

final class BlockSettingsForm implements Form{

    public function __construct(private Main $plugin, private Player $player, private int $borderSize, private string $worldName, private float $teleportRadius){}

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
            "title" => "§l§4Bor§cder §gBlock Options",
            "content" => [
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
				]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        if($data === null){
            return;
        }
        $blockName = (string) $data[0];
        $blockData = $this->fetchColorByInt($data[1]) ?? "red";
        $this->plugin->initializeWorld($this->worldName, [
			"world_name" => $this->worldName,
            "border_size" => $this->borderSize,
            "border_blockName" => $blockName,
            "border_blockData" => $blockData,
            "teleport_radius" => $this->teleportRadius,
            "particle_system" => false
        ]);
		$player->sendMessage(Main::PREFIX."Created a border for the world: ".$this->worldName);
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