<?php

declare(strict_types=1);

namespace Britt\Border;

use Britt\Config\Settings;
use pocketmine\block\Block;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\player\Player;
use pocketmine\world\World;
use function array_diff_key;
use function array_values;
use function count;
use function floor;
use function max;
use function min;
use function sqrt;

/**
 * @internal Draws the border wall with client-side (fake) blocks.
 *
 * Only the blocks that changed since the last update are sent: new wall blocks are added and blocks the player
 * moved away from are restored to the real world block. Nothing is sent while a player is far from the border.
 */
final class WallRenderer{

	private function __construct(){
		//NOOP
	}

	/**
	 * Returns the wall blocks a player at $position should see, keyed by World::blockHash().
	 *
	 * @return Vector3[]
	 * @phpstan-return array<int, Vector3>
	 */
	public static function calculate(Border $border, World $world, Vector3 $position, Settings $settings) : array{
		if(!$border->contains($position)){
			//players outside (damage mode) must be able to walk back in, so they only see the particles
			return [];
		}
		return $border->isRound() ?
			self::calculateRound($border, $world, $position, $settings) :
			self::calculateSquare($border, $world, $position, $settings);
	}

	/**
	 * @return Vector3[]
	 * @phpstan-return array<int, Vector3>
	 */
	private static function calculateSquare(Border $border, World $world, Vector3 $position, Settings $settings) : array{
		$viewDistance = $settings->wallViewDistance;
		$minX = $border->getMinX();
		$maxX = $border->getMaxX();
		$minZ = $border->getMinZ();
		$maxZ = $border->getMaxZ();

		$nearWest = $position->x - $minX <= $viewDistance;
		$nearEast = $maxX + 1 - $position->x <= $viewDistance;
		$nearNorth = $position->z - $minZ <= $viewDistance;
		$nearSouth = $maxZ + 1 - $position->z <= $viewDistance;
		if(!$nearWest && !$nearEast && !$nearNorth && !$nearSouth){
			return [];
		}

		$blockX = (int) floor($position->x);
		$blockY = (int) floor($position->y);
		$blockZ = (int) floor($position->z);
		$width = $settings->wallWidth;
		$minY = max($world->getMinY(), $blockY - $settings->wallHeight);
		$maxY = min($world->getMaxY() - 1, $blockY + $settings->wallHeight);
		$onlyAir = $settings->wallOnlyReplaceAir;

		$blocks = [];
		//the walls extend one block past each end to close the corners
		$fromZ = max($blockZ - $width, $minZ - 1);
		$toZ = min($blockZ + $width, $maxZ + 1);
		if($nearWest){
			self::addPlane($blocks, $world, true, $minX - 1, $fromZ, $toZ, $minY, $maxY, $onlyAir);
		}
		if($nearEast){
			self::addPlane($blocks, $world, true, $maxX + 1, $fromZ, $toZ, $minY, $maxY, $onlyAir);
		}
		$fromX = max($blockX - $width, $minX - 1);
		$toX = min($blockX + $width, $maxX + 1);
		if($nearNorth){
			self::addPlane($blocks, $world, false, $minZ - 1, $fromX, $toX, $minY, $maxY, $onlyAir);
		}
		if($nearSouth){
			self::addPlane($blocks, $world, false, $maxZ + 1, $fromX, $toX, $minY, $maxY, $onlyAir);
		}
		return $blocks;
	}

	/**
	 * Draws the ring of block columns just outside a round border, along the part of it nearest to the player.
	 *
	 * @return Vector3[]
	 * @phpstan-return array<int, Vector3>
	 */
	private static function calculateRound(Border $border, World $world, Vector3 $position, Settings $settings) : array{
		if($border->getDistanceToEdge($position) > $settings->wallViewDistance){
			return [];
		}
		[$edgeX, $edgeZ] = self::nearestEdgePoint($border, $position->x, $position->z);
		$reach = $settings->wallWidth + 0.5;
		$blockY = (int) floor($position->y);
		$minY = max($world->getMinY(), $blockY - $settings->wallHeight);
		$maxY = min($world->getMaxY() - 1, $blockY + $settings->wallHeight);

		//a ring column can be partly inside the circle: never draw the wall in the column the player stands in
		$playerX = (int) floor($position->x);
		$playerZ = (int) floor($position->z);

		$blocks = [];
		$fromX = (int) floor($edgeX - $reach) - 1;
		$toX = (int) floor($edgeX + $reach) + 1;
		$fromZ = (int) floor($edgeZ - $reach) - 1;
		$toZ = (int) floor($edgeZ + $reach) + 1;
		for($x = $fromX; $x <= $toX; ++$x){
			for($z = $fromZ; $z <= $toZ; ++$z){
				if(
					($x === $playerX && $z === $playerZ) ||
					(($x + 0.5 - $edgeX) ** 2 + ($z + 0.5 - $edgeZ) ** 2) > $reach * $reach ||
					!self::isRingColumn($border, $x, $z)
				){
					continue;
				}
				self::addColumn($blocks, $world, $x, $z, $minY, $maxY, $settings->wallOnlyReplaceAir);
			}
		}
		return $blocks;
	}

	/**
	 * Returns whether the column is outside the border and next to a column inside it: the wall goes there.
	 * Columns that only touch the border diagonally are left out: players can't fit through the gap between them.
	 */
	public static function isRingColumn(Border $border, int $x, int $z) : bool{
		return !$border->containsColumn($x, $z) && (
			$border->containsColumn($x + 1, $z) || $border->containsColumn($x - 1, $z) ||
			$border->containsColumn($x, $z + 1) || $border->containsColumn($x, $z - 1)
		);
	}

	/**
	 * Returns the point on the edge of a round border closest to the given coordinates.
	 *
	 * @return float[]
	 * @phpstan-return array{float, float}
	 */
	public static function nearestEdgePoint(Border $border, float $x, float $z) : array{
		$centerX = $border->getCenterX() + 0.5;
		$centerZ = $border->getCenterZ() + 0.5;
		$dx = $x - $centerX;
		$dz = $z - $centerZ;
		$distance = sqrt($dx * $dx + $dz * $dz);
		if($distance < 0.0001){
			$dx = 1.0;
			$dz = 0.0;
			$distance = 1.0;
		}
		$edge = $border->getRadius() + 0.5;
		return [$centerX + $dx / $distance * $edge, $centerZ + $dz / $distance * $edge];
	}

	/**
	 * @param Vector3[] $blocks
	 * @phpstan-param array<int, Vector3> $blocks
	 */
	private static function addColumn(array &$blocks, World $world, int $x, int $z, int $minY, int $maxY, bool $onlyAir) : void{
		for($y = $minY; $y <= $maxY; ++$y){
			if($onlyAir && !$world->getBlockAt($x, $y, $z)->canBeReplaced()){
				continue;
			}
			$blocks[World::blockHash($x, $y, $z)] = new Vector3($x, $y, $z);
		}
	}

	/**
	 * @param Vector3[] $blocks
	 * @phpstan-param array<int, Vector3> $blocks
	 */
	private static function addPlane(array &$blocks, World $world, bool $fixedX, int $fixed, int $from, int $to, int $minY, int $maxY, bool $onlyAir) : void{
		for($i = $from; $i <= $to; ++$i){
			self::addColumn($blocks, $world, $fixedX ? $fixed : $i, $fixedX ? $i : $fixed, $minY, $maxY, $onlyAir);
		}
	}

	/**
	 * Works out what changed since the wall was last sent to the player, and records $blocks as the shown wall.
	 *
	 * @param Vector3[] $blocks
	 * @phpstan-param array<int, Vector3> $blocks
	 *
	 * @return Vector3[][] the blocks to draw and the blocks to restore to the real world block
	 * @phpstan-return array{array<int, Vector3>, array<int, Vector3>}
	 */
	public static function diff(PlayerSession $session, string $worldName, array $blocks, int $runtimeId) : array{
		if($session->wallWorld !== $worldName){
			//blocks shown in another world were discarded by the client when it changed world
			$session->wallBlocks = [];
		}
		$draw = $runtimeId !== $session->wallRuntimeId ? $blocks : array_diff_key($blocks, $session->wallBlocks);
		$restore = array_diff_key($session->wallBlocks, $blocks);

		$session->wallBlocks = $blocks;
		$session->wallWorld = count($blocks) > 0 ? $worldName : null;
		$session->wallRuntimeId = $runtimeId;
		return [$draw, $restore];
	}

	/**
	 * Shows $blocks as wall blocks to the player, restoring any previously shown blocks that are no longer included.
	 *
	 * @param Vector3[] $blocks
	 * @phpstan-param array<int, Vector3> $blocks
	 */
	public static function send(Player $player, PlayerSession $session, World $world, array $blocks, Block $wallBlock) : void{
		$network = $player->getNetworkSession();
		$runtimeId = $network->getTypeConverter()->getBlockTranslator()->internalIdToNetworkId($wallBlock->getStateId());
		[$draw, $restore] = self::diff($session, $world->getFolderName(), $blocks, $runtimeId);

		self::draw($player, $draw, $runtimeId);
		if(count($restore) > 0){
			self::restore($player, $world, $restore);
		}
	}

	/**
	 * Sends fake blocks to the player without recording them. Used by send() and to repair parts of the wall.
	 *
	 * @param Vector3[] $blocks
	 */
	public static function draw(Player $player, array $blocks, int $runtimeId) : void{
		$network = $player->getNetworkSession();
		foreach($blocks as $position){
			$network->sendDataPacket(UpdateBlockPacket::create(
				BlockPosition::fromVector3($position),
				$runtimeId,
				UpdateBlockPacket::FLAG_NETWORK,
				UpdateBlockPacket::DATA_LAYER_NORMAL
			));
		}
	}

	/**
	 * Removes all wall blocks shown to the player.
	 */
	public static function clear(Player $player, PlayerSession $session) : void{
		if(count($session->wallBlocks) > 0 && $player->isConnected()){
			$world = $player->getWorld();
			if($world->getFolderName() === $session->wallWorld){
				self::restore($player, $world, $session->wallBlocks);
			}
		}
		$session->wallBlocks = [];
		$session->wallWorld = null;
	}

	/**
	 * @param Vector3[] $blocks
	 */
	private static function restore(Player $player, World $world, array $blocks) : void{
		$network = $player->getNetworkSession();
		foreach($world->createBlockUpdatePackets(array_values($blocks)) as $packet){
			$network->sendDataPacket($packet);
		}
	}
}
