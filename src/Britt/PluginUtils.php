<?php

declare(strict_types=1);

namespace Britt;

use pocketmine\player\Player;
use pocketmine\world\{Position, World};
use pocketmine\math\Vector3;
use pocketmine\math\AxisAlignedBB;
use pocketmine\item\{ItemBlock, ItemTypeIds, VanillaItems, Item, StringToItemParser};
use pocketmine\block\{Block, VanillaBlocks, utils\DyeColor};
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\types\LevelEvent;
use pocketmine\network\mcpe\protocol\types\ParticleIds;
use pocketmine\world\particle\FloatingTextParticle;
use pocketmine\color\Color;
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

    public function createParticleWall(Player $player, Position $position){
        for($i = 0; $i <= 1; ++$i){
            $vector3 = new Vector3($position->getX(), $position->getY(), $position->getZ());
            $pk1 = LevelEventPacket::standardParticle(ParticleIds::REDSTONE, 0, $vector3->floor()->add(0.5, 0.5, 0.5));
            $pk2 = LevelEventPacket::standardParticle(ParticleIds::RISING_RED_DUST, 0, $vector3->floor()->add(0.5, 0.5, 0.5));
            $player->getNetworkSession()->sendDataPacket($pk1, true);
            $player->getNetworkSession()->sendDataPacket($pk2, true);
            // $ft = new FloatingTextParticle("§r§l§6»§r §l§4Bor§fder §r§l§6«§r","");
            // $ft->setInvisible(false);
            // $player->getWorld()->addParticle($vector3->floor()->add(0.5, 0.5, 0.5), $ft);
        }
    }

    public function createBorderWall(Player $player, Position $position){
        $data = $this->plugin->getWorldManager($player->getWorld()->getFolderName())->getManagerData();
        $v = $data["border_blockData"];
        $blockName = $data["border_blockName"];
        $blockCreate = StringToItemParser::getInstance()->parse($blockName)->getBlock();
        if($v !== "none" || $v === null){
            $color = $this->fetchColor($v);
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
			soundName: "random.border",
			x: $position->getX(),
			y: $position->getY(),
			z: $position->getZ(),
			volume: 0.50,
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