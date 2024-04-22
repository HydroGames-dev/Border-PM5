<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;

final class BorderShrinkForm implements Form{

    public function __construct(private Main $plugin, private Player $player){}

	public function jsonSerialize() : array{
        $current = $this->plugin->getWorldManager($this->player->getWorld()->getFolderName())->getBorderRadius();
        return [
            "type" => "custom_form",
            "title" => "§l§4Bor§cder §gShrink Menu",
            "content" => [
                [
                    "type" => "input",
                    "text" => "§3From§8:§7(Current border size)",
                    "default" => "{$current}"
                ],
                [
                    "type" => "input",
                    "text" => "§3To§8:§7(Border size to shrink to)",
                    "default" => "5"
                ],
                [
                    "type" => "input",
                    "text" => "§3Speed§8:§7(seconds between each shrink step)",
                    "default" => "1"
                ]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        if($data === null){
            return;
        }
        $from = (int) $data[0];
        $to = (int) $data[1];
        $speed = (int) $data[2];
        if($from <= 0 || $to <= 0 || $speed <= 0) {
            $player->sendMessage(Main::PREFIX."Values must be greater than 0.");
            return;
        }
        if($from <= $to) {
            $player->sendMessage(Main::PREFIX."To size must be smaller than from size.");
            return;
        }
        $this->plugin->getWorldManager($this->player->getWorld()->getFolderName())->shrinkBorder($player, $from, $to, $speed);
        $player->sendMessage(Main::PREFIX."§aShrinking the border from '{$from} to '{$to}' at the speed of '{$speed}'");
	}
}