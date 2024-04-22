<?php

declare(strict_types=1);

namespace Britt;

use pocketmine\event\Listener;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\scheduler\Task;
use pocketmine\scheduler\CancelTaskException;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\world\{Position, World};
use pocketmine\math\Vector3;
use pocketmine\math\AxisAlignedBB;
use Britt\Main;

class Manager implements Listener {

    public Main $plugin;
    public ?World $borderWorld;
    public int $x;
    public int $z;
    public int $radius;
    public int $minX;
    public int $minZ;
    public int $maxX;
    public int $maxZ;
    public array $previousBlocks = [];
    public $nearBorder = [];
    public $lastBorderCheck = [];

    public function __construct(Main $plugin, string $worldName, array $settings){
        $this->plugin = $plugin;
        $this->borderWorld = Server::getInstance()->getWorldManager()->getWorldByName($worldName);
        $this->initializeBorder($settings["border_size"]);
    }

    public function getPlugin(): Main{
        return $this->plugin;
    }

    public function getManagerData(){
        $a = $this->plugin->getWorldData($this->getBorderWorldName());
        return $a;
    }

    public function getBorderWorld(): ?World{
        return $this->borderWorld;
    }

    public function getBorderWorldName(): ?string{
        return $this->borderWorld->getFolderName();
    }

    public function getBorderX(): ?int{
        return $this->x;
    }

    public function getBorderY(): ?int{
        return $this->borderWorld->getHighestBlockAt($this->x, $this->z);
    }

    public function getBorderZ(): ?int{
        return $this->x;
    }

    public function getBorderRadius(): ?int{
        return $this->radius ?? null;
    }

    public function getBorderSize(): ?string{
        $size = (int) $this->radius;
        return "§7{$size}§r§6x§7{$size}";
    }

    public function getBorderTeleportRadius(): float|int|null{
        $data = $this->plugin->getWorldData($this->getBorderWorldName());
        return $data["teleport_radius"] ?? 2.0;
    }

    public function hasParticleSystem(): bool{
        $data = $this->plugin->getWorldData($this->getBorderWorldName());
        return $data["particle_system"] ?? false;
    }

    public function getBorderBlockName(){
        $data = $this->plugin->getWorldData($this->getBorderWorldName());
        return $data["border_blockName"];
    }

    public function hasBorderBlockData(){
        $data = $this->plugin->getWorldData($this->getBorderWorldName());
        $v = $data["border_blockData"];
        if($v !== "none" || $v === null){
            $text = "Yes, Block Color: {$v}";
            return $text;
        }else{
            $text = "No, its set to null";
            return $text;
        }
    }

    public function createBorderAABB(): ?AxisAlignedBB{
        $v1 = new Vector3($this->minX, -63, $this->minZ);
        $v2 = new Vector3($this->maxX, 319, $this->maxZ);
        return $this->getPlugin()->getUtils()->createAxisAlignedBB($v1, $v2);
    }

    public function initializeBorder(int $size){
        $this->radius = $size;
        $this->x = $this->borderWorld->getSpawnLocation()->asVector3()->floor()->getFloorX();
        $this->z = $this->borderWorld->getSpawnLocation()->asVector3()->floor()->getFloorZ();
        $this->minX = (int) -$this->radius;
        $this->maxX = (int) $this->radius;
        $this->minZ = (int) -$this->radius;
        $this->maxZ = (int) $this->radius;
    }

    public function updateBorder(int $size){
        $this->initializeBorder($size);
    }

    public function shrinkBorder(Player $player, int $from, int $to, int $speed): void{
        $task = new class($this, $player, $from, $to) extends Task {
            private $manager;
            private $player;
            private $from;
            private $to;
            public function __construct(Manager $manager, Player $player, int $from, int $to) {
                $this->manager = $manager;
                $this->player = $player;
                $this->from = $from;
                $this->to = $to;
            }
            public function onRun() : void{
                $currentSize = $this->manager->getBorderRadius();
                if($currentSize > $this->to) {
                    $newSize = $currentSize - 1;
                    $this->manager->updateBorder($newSize);
                } else {
                    $this->player->sendMessage(Main::PREFIX."Border has reached the targeted size.");
                    throw new CancelTaskException();
                }
            }
        };
        $this->getPlugin()->getScheduler()->scheduleRepeatingTask($task, 20 * $speed);
    }

    public function isInsideBorder(Position $position): bool{
        $vec = $position->asVector3()->floor();
        $x = $vec->getFloorX();
        $z = $vec->getFloorZ();
        return $x >= $this->minX && $x <= $this->maxX && $z >= $this->minZ && $z <= $this->maxZ;
    }

    public function isOutsideBorder(Position $position): bool{
        return !$this->isInsideBorder($position);
    }

    public function getDistanceFromBorder(Position $position): float|int|null{
        $x = $position->asVector3()->floor()->getFloorX();
        $z = $position->asVector3()->floor()->getFloorZ();
        $distanceX = min(abs($x - $this->minX), abs($x - $this->maxX));
        $distanceZ = min(abs($z - $this->minZ), abs($z - $this->maxZ));
        return min($distanceX, $distanceZ);
    }

    public function checkPosition(Position $position): Position{
        $x = $position->asVector3()->floor()->getFloorX();
        $y = $position->asVector3()->floor()->getFloorY();
        $z = $position->asVector3()->floor()->getFloorZ();
        $range = $this->getBorderTeleportRadius();
        if($x <= $this->minX){
            $x = (int)($this->minX + $range);
        }elseif($x >= $this->maxX){
            $x = (int)($this->maxX - $range);
        }
        if($z <= $this->minZ){
            $z = (int)($this->minZ + $range);
        }elseif($z >= $this->maxZ){
            $z = (int)($this->maxZ - $range);
        }
        $y = $this->borderWorld->getHighestBlockAt($x, $z);
        return new Position($x, (int)($y + 1), $z, $this->borderWorld);
    }

    public function checkBorderWall(Player $player){
        $world = $this->borderWorld;
        $playerPos = $player->getPosition()->asVector3()->floor();
        $removeBlocks = $this->previousBlocks;
        $blocksPos = [];
        foreach($this->fetchBorderLocation($world, $playerPos) as $nearbyBlock){
            $pos = Position::fromObject($nearbyBlock, $world);
            $blockPosString = $pos->__toString();
            $blocksPos[$blockPosString] = $pos;
            if(isset($removeBlocks[$blockPosString])){
                unset($removeBlocks[$blockPosString]);
            }
            $data = $this->getManagerData();
            if($data["particle_system"] === true){
                for($i = 0; $i <= 1; ++$i){
                    $this->getPlugin()->getUtils()->createParticleWall($player, $pos);
                }
            }else{
                $this->getPlugin()->getUtils()->createBorderWall($player, $pos);
            }
        }
        $this->previousBlocks = $blocksPos;
        $this->getPlugin()->getScheduler()->scheduleDelayedTask(new class($this, $removeBlocks, $player, $world) extends Task{
            private $manager;
            private $removeBlocks;
            private $player;
            private $world;
            public function __construct(Manager $manager, array $removeBlocks, Player $player, World $world){
                $this->manager = $manager;
                $this->removeBlocks = $removeBlocks;
                $this->player = $player;
                $this->world = $world;
            }
            public function onRun() : void{
                foreach($this->removeBlocks as $blockPos){
                    $block = $this->world->getBlock($blockPos->asVector3()->floor());
                    $this->manager->getPlugin()->getUtils()->resetBlocks($this->player, $block, $blockPos);
                }
                $this->removeBlocks = [];
            }
        }, 2 * 20);
    }

    public function onPlayerMove(PlayerMoveEvent $event): void{
        $player = $event->getPlayer();
        $to = $event->getTo()->asPosition();
        $uuid = $player->getUniqueId()->toString();
        if ($this->nearBorder[$uuid] ?? false && $this->isPositionChanged($player, $to)) {
            $this->nearBorder[$uuid] = false;
        }
        if($this->borderWorld !== null && $player->getWorld()->getFolderName() === $this->getBorderWorldName()){
            if(isset($this->nearBorder[$uuid]) && $this->nearBorder[$uuid]){
                return;
            }
            if(!$this->isInsideBorder($to)){
                $this->getPlugin()->getUtils()->sendWallBlockSound($player);
                $player->teleport($this->checkPosition($to));
                $player->sendTitle("§r§l§6»§r §l§4Bor§fder §r§l§6«§r", "§eYou can not exit the §r§4Bor§cder§r§5!§r");
                return;
            }
            $borderDistance = $this->getDistanceFromBorder($to);
            if($borderDistance >= 0.0 && $borderDistance <= 2.0){
                if (!$this->isCooldownExpired($uuid)) {
                    return;
                }
                $this->checkBorderWall($player);
                $this->nearBorder[$uuid] = true;
            }else{
                unset($this->nearBorder[$uuid]);
            }
        }
    }

    public function isPositionChanged(Player $player, Position $to): bool {
        $currentPos = $player->getPosition()->asVector3()->floor();
        return $currentPos->getX() !== $to->asVector3()->floor()->getX() || $currentPos->getY() !== $to->asVector3()->floor()->getY() || $currentPos->getZ() !== $to->asVector3()->floor()->getZ();
    }

    public function isCooldownExpired(string $uuid): bool {
        $currentTime = microtime(true);
        if (!isset($this->lastBorderCheck[$uuid])) {
            $this->lastBorderCheck[$uuid] = $currentTime;
            return true;
        }
        $lastCheckTime = $this->lastBorderCheck[$uuid];
        $cooldown = 0.40;
        if ($currentTime - $lastCheckTime >= $cooldown) {
            $this->lastBorderCheck[$uuid] = $currentTime;
            return true;
        }
        return false;
    }

    public function fetchBorderLocation(World $world, Vector3 $vec): \Generator{
        $radius = 1;
        $borderX = $this->x;
        $borderZ = $this->z;
        $vector = $vec->floor();
        for($x = -$radius; $x <= $radius; $x++){
            for($z = -$radius; $z <= $radius; $z++){
                $borderPosX = min(max($borderX + $x, $this->minX), $this->maxX);
                $borderPosZ = min(max($borderZ + $z, $this->minZ), $this->maxZ);
                for($y = 0; $y <= 2; $y++){
                    if($this->isInsideBorder($cPos = Position::fromObject($vector->add($borderPosX, $y, $borderPosZ), $world))){
                        continue;
                    }
                    yield $cPos->asVector3()->floor();
                }
            }
        }
    }
}