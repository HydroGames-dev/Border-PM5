<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;

final class BorderSettingsForm implements Form{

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
			"light_gray",
			"cyan",
			"purple",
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
					"text" => "§3Border World§8:§r",
					"default" => "world"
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
		if($data[4] <= 16.0){
			$teleportRadius = (int) $data[4] ?? 2.0;
		}else{
			$teleportRadius = 2.0;
		}
        $worldName = (string) $data[1] ?? "world";
		$blockName = (string) $data[2] ?? "stained_hardened_glass";
		$blockColor = $this->fetchColorByInt($data[3]) ?? "red";
		$this->plugin->getConfig()->set("border-size", $size);
		$this->plugin->getConfig()->set("world-foldername", $worldName);
		$this->plugin->getConfig()->set("border-blockName", $blockName);
		$this->plugin->getConfig()->set("border-blockData", $blockColor);
		$this->plugin->getConfig()->set("teleport-radius", $teleportRadius);
        $this->plugin->getConfig()->save();
        $this->plugin->getConfig()->reload();
		$world = Server::getInstance()->getWorldManager()->getWorldByName($worldName);
		$this->plugin->getManager()->updateBorder($size, $world);
        $player->sendMessage(Main::PREFIX."§aUpdated Border Settings");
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