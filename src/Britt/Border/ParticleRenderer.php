<?php

declare(strict_types=1);

namespace Britt\Border;

use Britt\Config\Settings;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\SpawnParticleEffectPacket;
use pocketmine\network\mcpe\protocol\types\DimensionIds;
use pocketmine\player\Player;
use function abs;
use function atan2;
use function ceil;
use function cos;
use function floor;
use function max;
use function min;
use function sin;
use const M_PI;

/**
 * @internal Draws the border as glowing particles along the edge, near the player.
 *
 * The bundled resource pack has a "glare" effect for every wall colour, in three variants: flat along X walls,
 * flat along Z walls, and rounder for round borders. Each emitter fills a 2 x 2 block patch of the wall with
 * a few drifting sparkles, so only a handful of packets is needed per refresh.
 */
final class ParticleRenderer{

	public const AXIS_X = "x";
	public const AXIS_Z = "z";
	public const AXIS_ROUND = "r";

	/** Blocks between the emitters of the bundled effects (each covers 2 x 2 blocks). */
	private const PACK_SPACING = 2;

	private function __construct(){
		//NOOP
	}

	/**
	 * Returns the name of the bundled effect for a wall colour and side, e.g. "border:glare_red_x".
	 */
	public static function getPackEffect(string $wallColor, string $axis) : string{
		//blocks without a colour (glass, barriers...) and invalid colours glow in the default colour
		$color = WallBlockParser::parseColor($wallColor) !== null ? WallBlockParser::normalizeColor($wallColor) : WallBlockParser::DEFAULT_COLOR;
		return "border:glare_" . $color . "_" . $axis;
	}

	/**
	 * Returns the particle emitters a player at $position should see: positions on the edge with their effect names.
	 *
	 * @return array{Vector3, string}[]
	 * @phpstan-return list<array{Vector3, string}>
	 */
	public static function calculate(Border $border, Vector3 $position, Settings $settings) : array{
		$auto = $settings->particleEffect === Settings::PARTICLE_EFFECT_AUTO;
		$spacing = $auto ? self::PACK_SPACING : 1;
		$effect = fn(string $axis) : string => $auto ? self::getPackEffect($border->getWallColor(), $axis) : $settings->particleEffect;

		$blockY = (int) floor($position->y);
		$layers = [];
		for($y = $blockY - $settings->wallHeight; $y <= $blockY + $settings->wallHeight + 1; $y += $spacing){
			$layers[] = $y + $spacing / 2;
		}

		$particles = [];
		if($border->isRound()){
			self::addArc($particles, $border, $position, $settings, $spacing, $layers, $effect(self::AXIS_ROUND));
			return $particles;
		}

		$viewDistance = $settings->wallViewDistance;
		$width = $settings->wallWidth;
		$minX = $border->getMinX();
		$maxX = $border->getMaxX() + 1;
		$minZ = $border->getMinZ();
		$maxZ = $border->getMaxZ() + 1;
		$blockX = (int) floor($position->x);
		$blockZ = (int) floor($position->z);

		//walls along the edge lines, on the stretch next to the player
		$fromZ = max($blockZ - $width, $minZ);
		$toZ = min($blockZ + $width + 1, $maxZ);
		foreach([$minX, $maxX] as $x){
			if(abs($position->x - $x) <= $viewDistance){
				for($z = $fromZ; $z < $toZ; $z += $spacing){
					foreach($layers as $y){
						$particles[] = [new Vector3($x, $y, $z + $spacing / 2), $effect(self::AXIS_X)];
					}
				}
			}
		}
		$fromX = max($blockX - $width, $minX);
		$toX = min($blockX + $width + 1, $maxX);
		foreach([$minZ, $maxZ] as $z){
			if(abs($position->z - $z) <= $viewDistance){
				for($x = $fromX; $x < $toX; $x += $spacing){
					foreach($layers as $y){
						$particles[] = [new Vector3($x + $spacing / 2, $y, $z), $effect(self::AXIS_Z)];
					}
				}
			}
		}
		return $particles;
	}

	/**
	 * @param array{Vector3, string}[] $particles
	 * @param float[]                  $layers
	 * @phpstan-param list<array{Vector3, string}> $particles
	 * @phpstan-param list<float|int> $layers
	 */
	private static function addArc(array &$particles, Border $border, Vector3 $position, Settings $settings, int $spacing, array $layers, string $effect) : void{
		if(abs($border->getDistanceToEdge($position)) > $settings->wallViewDistance){
			return;
		}
		$centerX = $border->getCenterX() + 0.5;
		$centerZ = $border->getCenterZ() + 0.5;
		$edge = $border->getRadius() + 0.5;
		$angle = atan2($position->z - $centerZ, $position->x - $centerX);
		$step = $spacing / $edge;
		$count = (int) min(ceil(($settings->wallWidth + 1) / $spacing), floor(M_PI / $step));
		for($i = -$count; $i <= $count; ++$i){
			$x = $centerX + cos($angle + $i * $step) * $edge;
			$z = $centerZ + sin($angle + $i * $step) * $edge;
			foreach($layers as $y){
				$particles[] = [new Vector3($x, $y, $z), $effect];
			}
		}
	}

	/**
	 * @param array{Vector3, string}[] $particles
	 * @phpstan-param list<array{Vector3, string}> $particles
	 */
	public static function send(Player $player, array $particles) : void{
		$network = $player->getNetworkSession();
		foreach($particles as [$position, $effect]){
			$network->sendDataPacket(SpawnParticleEffectPacket::create(DimensionIds::OVERWORLD, -1, $position, $effect, null));
		}
	}
}
