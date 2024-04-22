<?php

declare(strict_types=1);

namespace Britt\Forms;

use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\form\Form;
use Britt\Main;

final class ParticleSettingsForm implements Form{

    public function __construct(private Main $plugin, private Player $player, private int $borderSize, private string $worldName, private float $teleportRadius){}

	public function jsonSerialize() : array{
        $options = [];
        return [
            "type" => "custom_form",
            "title" => "§l§4Bor§cder §gParticle Options",
            "content" => [
                [
                    "type" => "dropdown",
                    "text" => "§3Particle Name§8:§r",
                    "options" => $options,
					"default" => 0
                ]
            ]
        ];
    }

    public function handleResponse(Player $player, $data) : void{
        if($data === null){
            return;
        }
        $particleName = (string) $data[0];
        $this->plugin->initializeWorld($this->worldName, [
            "border_size" => $this->borderSize,
            "teleport_radius" => $this->teleportRadius,
            "particle_system" => true,
            "particle_name" => $particleName
        ]);
	}
}