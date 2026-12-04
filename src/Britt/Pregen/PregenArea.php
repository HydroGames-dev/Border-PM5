<?php

declare(strict_types=1);

namespace Britt\Pregen;

use Britt\Border\Border;
use pocketmine\world\format\Chunk;
use function ceil;
use function floor;
use function max;
use function min;
use function sqrt;

/**
 * The chunks to pre-generate for a border: every chunk that overlaps the border (plus a margin), visited in a spiral
 * from the centre so the land nearest to spawn is ready first.
 */
final class PregenArea{

	/**
	 * @param int[][] $rows chunk Z => [first chunk X, last chunk X]
	 * @phpstan-param array<int, array{int, int}> $rows
	 */
	private function __construct(
		private readonly int $centerChunkX,
		private readonly int $centerChunkZ,
		private readonly int $minChunkX,
		private readonly int $maxChunkX,
		private readonly int $minChunkZ,
		private readonly int $maxChunkZ,
		private readonly array $rows,
		private readonly int $total
	){}

	/**
	 * Returns how many chunks are in the box around the border and its margin. The area itself is smaller for round
	 * borders. Use this to refuse huge borders before calling {@link fromBorder()}.
	 */
	public static function getBoxSize(Border $border, int $margin) : int{
		$width = (($border->getMaxX() + $margin) >> Chunk::COORD_BIT_SIZE) - (($border->getMinX() - $margin) >> Chunk::COORD_BIT_SIZE) + 1;
		$length = (($border->getMaxZ() + $margin) >> Chunk::COORD_BIT_SIZE) - (($border->getMinZ() - $margin) >> Chunk::COORD_BIT_SIZE) + 1;
		return $width * $length;
	}

	/**
	 * @param int $margin extra blocks to generate around the border, so the land just past the edge is ready too
	 */
	public static function fromBorder(Border $border, int $margin) : self{
		$margin = max(0, $margin);
		$minChunkX = ($border->getMinX() - $margin) >> Chunk::COORD_BIT_SIZE;
		$maxChunkX = ($border->getMaxX() + $margin) >> Chunk::COORD_BIT_SIZE;
		$minChunkZ = ($border->getMinZ() - $margin) >> Chunk::COORD_BIT_SIZE;
		$maxChunkZ = ($border->getMaxZ() + $margin) >> Chunk::COORD_BIT_SIZE;

		$rows = [];
		$total = 0;
		$size = 1 << Chunk::COORD_BIT_SIZE;
		$centerX = $border->getCenterX() + 0.5;
		$centerZ = $border->getCenterZ() + 0.5;
		$reach = $border->getRadius() + 0.5 + $margin;
		for($chunkZ = $minChunkZ; $chunkZ <= $maxChunkZ; ++$chunkZ){
			if(!$border->isRound()){
				$rows[$chunkZ] = [$minChunkX, $maxChunkX];
				$total += $maxChunkX - $minChunkX + 1;
				continue;
			}
			//the part of the circle in this row of chunks is widest at the chunk edge nearest the centre
			$fromZ = $chunkZ * $size;
			$dz = max(0.0, $fromZ - $centerZ, $centerZ - ($fromZ + $size));
			if($dz >= $reach){
				continue;
			}
			$halfWidth = sqrt($reach * $reach - $dz * $dz);
			$first = max($minChunkX, (int) ceil(($centerX - $halfWidth - $size) / $size));
			$last = min($maxChunkX, (int) floor(($centerX + $halfWidth) / $size));
			if($first <= $last){
				$rows[$chunkZ] = [$first, $last];
				$total += $last - $first + 1;
			}
		}

		return new self(
			$border->getCenterX() >> Chunk::COORD_BIT_SIZE,
			$border->getCenterZ() >> Chunk::COORD_BIT_SIZE,
			$minChunkX,
			$maxChunkX,
			$minChunkZ,
			$maxChunkZ,
			$rows,
			$total
		);
	}

	/** Number of chunks in the area. */
	public function getTotal() : int{
		return $this->total;
	}

	public function includes(int $chunkX, int $chunkZ) : bool{
		$row = $this->rows[$chunkZ] ?? null;
		return $row !== null && $chunkX >= $row[0] && $chunkX <= $row[1];
	}

	/**
	 * Yields every chunk of the area once, as [chunk X, chunk Z], in rings around the centre chunk.
	 *
	 * @return \Generator<int, array{int, int}, void, void>
	 */
	public function getChunks() : \Generator{
		$cx = $this->centerChunkX;
		$cz = $this->centerChunkZ;
		$rings = max($cx - $this->minChunkX, $this->maxChunkX - $cx, $cz - $this->minChunkZ, $this->maxChunkZ - $cz);
		if($this->includes($cx, $cz)){
			yield [$cx, $cz];
		}
		for($r = 1; $r <= $rings; ++$r){
			//clockwise around the ring: top edge, right edge, bottom edge, left edge (each corner once)
			for($x = $cx - $r; $x < $cx + $r; ++$x){
				if($this->includes($x, $cz - $r)){
					yield [$x, $cz - $r];
				}
			}
			for($z = $cz - $r; $z < $cz + $r; ++$z){
				if($this->includes($cx + $r, $z)){
					yield [$cx + $r, $z];
				}
			}
			for($x = $cx + $r; $x > $cx - $r; --$x){
				if($this->includes($x, $cz + $r)){
					yield [$x, $cz + $r];
				}
			}
			for($z = $cz + $r; $z > $cz - $r; --$z){
				if($this->includes($cx - $r, $z)){
					yield [$cx - $r, $z];
				}
			}
		}
	}
}
