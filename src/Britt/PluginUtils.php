<?php

declare(strict_types=1);

namespace Britt;

use pocketmine\player\Player;
use pocketmine\world\{Position, World};
use pocketmine\math\Vector3;
use pocketmine\math\AxisAlignedBB;
use pocketmine\item\{ItemBlock, ItemTypeIds, VanillaItems, Item, StringToItemParser};
use pocketmine\block\{Block, VanillaBlocks, utils\DyeColor};
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\{UpdateBlockPacket, types\BlockPosition};
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use Britt\Main;
use function strtoupper;

class PluginUtils{

    public Main $plugin;

    public function __construct(Main $plugin){
        $this->plugin = $plugin;
    }

    public function getBorderBlockName(){
        $name = $this->plugin->getConfig()->get("border-blockName");
        return $name;
    }

    public function hasBorderBlockData(){
        $data = $this->plugin->getConfig()->get("border-blockData", "none") ?? null;
        if($data !== "none" || $data === null){
            $text = "Yes, Block Color: {$data}";
            return $text;
        }else{
            $text = "No, its set to null";
            return $text;
        }
    }

    public function createBorderWall(Player $player, Position $position){
        $data = $this->plugin->getConfig()->get("border-blockData", "none") ?? null;
        $blockName = $this->plugin->getConfig()->get("border-blockName", "stained_hardened_glass");
        $blockCreate = StringToItemParser::getInstance()->parse($blockName)->getBlock();
        if($data !== "none" || $data === null){
            $color = $this->fetchColor($data);
            $block = $blockCreate->setColor($color)->getStateId();
        }else{
            $block = $blockCreate->getStateId();
        }
        $vector3 = new Vector3($position->getX(), $position->getY(), $position->getZ());
        $id = TypeConverter::getInstance()->getBlockTranslator()->internalIdToNetworkId($block);
        $pk = UpdateBlockPacket::create(
            BlockPosition::fromVector3($vector3),
            $id,
            UpdateBlockPacket::FLAG_NETWORK,
            UpdateBlockPacket::DATA_LAYER_NORMAL
        );
        $player->getNetworkSession()->sendDataPacket($pk, true);
    }

    public function resetBlocks(Player $player, Block $block, Position $blockPos){
        $id = TypeConverter::getInstance()->getBlockTranslator()->internalIdToNetworkId($block->getStateId());
        $pk = UpdateBlockPacket::create(
            new BlockPosition($blockPos->asVector3()->getFloorX(), $blockPos->asVector3()->getFloorY(), $blockPos->asVector3()->getFloorZ()),
            $id,
            UpdateBlockPacket::FLAG_NETWORK,
            UpdateBlockPacket::DATA_LAYER_NORMAL
        );
        $player->getNetworkSession()->sendDataPacket($pk, false);
    }

    public function createAxisAlignedBB(Vector3 $p1, Vector3 $p2): ?AxisAlignedBB{
        $x1 = min($p1->getFloorX(), $p2->getFloorX());
        $y1 = min($p1->getFloorY(), $p2->getFloorY());
        $z1 = min($p1->getFloorZ(), $p2->getFloorZ());
        $x2 = max($p1->getFloorX(), $p2->getFloorX());
        $y2 = max($p1->getFloorY(), $p2->getFloorY());
        $z2 = max($p1->getFloorZ(), $p2->getFloorZ());
        return new AxisAlignedBB($x1, $y1, $z1, $x2, $y2, $z2);
    }

    public function sendWallBlockSound(Player $player): void{
		$position = $player->getPosition();
		$player->getNetworkSession()->sendDataPacket(PlaySoundPacket::create(
			soundName: "random.border", // custom sound
			x: $position->getX(),
			y: $position->getY(),
			z: $position->getZ(),
			volume: 1.0,
			pitch: 1.0
		), true);
	}

    public function fetchColor(string $colorname): ?DyeColor{
        $colorname = strtoupper($colorname);
        switch($colorname){
            case 'WHITE':
                return DyeColor::WHITE();
            case 'ORANGE':
                return DyeColor::ORANGE();
            case 'MAGENTA':
                return DyeColor::MAGENTA();
            case 'LIGHT_BLUE':
                return DyeColor::LIGHT_BLUE();
            case 'YELLOW':
                return DyeColor::YELLOW();
            case 'LIME':
                return DyeColor::LIME();
            case 'PINK':
                return DyeColor::PINK();
            case 'GRAY':
                return DyeColor::GRAY();
            case 'LIGHT_GRAY':
                return DyeColor::LIGHT_GRAY();
            case 'CYAN':
                return DyeColor::CYAN();
            case 'PURPLE':
                return DyeColor::PURPLE();
            case 'BLUE':
                return DyeColor::BLUE();
            case 'BROWN':
                return DyeColor::BROWN();
            case 'GREEN':
                return DyeColor::GREEN();
            case 'RED':
                return DyeColor::RED();
            case 'BLACK':
                return DyeColor::BLACK();
            case 'NONE':
                return null;
            default:
                return null;
        }
    }

}