<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\form\Form;
use Britt\Main;

final class BorderViewForm implements Form{

    public function __construct(private Main $plugin, private Player $player){}

	public function jsonSerialize() : array{
        $world = $this->player->getWorld()->getFolderName();
        $borderRadius= $this->plugin->getWorldManager($world)->getBorderRadius();
        $borderSize = $this->plugin->getWorldManager($world)->getBorderSize();
        $borderX = $this->plugin->getWorldManager($world)->getBorderX();
        $borderZ = $this->plugin->getWorldManager($world)->getBorderZ();
        $borderY = $this->plugin->getWorldManager($world)->getBorderY();
        $borderTeleportRadius = $this->plugin->getWorldManager($world)->getBorderTeleportRadius();
        $borderBlockName = $this->plugin->getWorldManager($world)->getBorderBlockName();
        $borderBlockData = $this->plugin->getWorldManager($world)->hasBorderBlockData();
        $borderWorld = $this->plugin->getWorldManager($world)->getBorderWorld()->getFolderName() ?? "world";
        return [
            "type" => "form",
            "title" => "§l§4Bor§cder §gSettings Viewer",
            "content" => "§3Border Radius§8: §7".$borderRadius."\n" .
            "§3Border Size§8: §7{$borderSize}\n" .
            "§3Border World§8: §7{$borderWorld}\n" .
            "§3Block Name§8: §7{$borderBlockName}\n" .
            "§3Block has BlockData§8: §7{$borderBlockData}\n" .
            "§3Border Center§8: §eX: §f{$borderX} §6| §eY: §f{$borderY} §6| §eZ: §f{$borderZ}\n" .
            "§3Teleport Radius§8: §7{$borderTeleportRadius}",
            "buttons" => [
                ["text" => "§l§cClose Viewer", "image" => ["type" => "path", "data" => "textures/ui/redX1.png"]]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        if ($data !== null) {
            
        }
	}
}