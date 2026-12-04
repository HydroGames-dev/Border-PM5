<?php

/**
 * Builds the resource pack bundled with the plugin (resources/BorderPack.zip) from pack/BorderPack.
 *
 * It first generates the glowing border particles: one "glare" effect per wall colour, in three variants (flat along
 * X walls, flat along Z walls, rounder for round borders), and their glow/sparkle texture. Then it zips the pack.
 *
 * Usage: php tools/build-pack.php
 */

declare(strict_types=1);

const PACK_DIR = __DIR__ . "/../pack/BorderPack";
const OUTPUT = __DIR__ . "/../resources/BorderPack.zip";
const TEXTURE = "textures/particle/border_glare";
/** Fixed timestamp for the zip entries, so building twice gives the same file. */
const ZIP_TIME = 1735689600;

/**
 * Glow colours (red, green, blue from 0 to 1) for the wall colours. Brighter than the dyes, because they glow.
 */
const COLORS = [
	"white" => [1.0, 1.0, 1.0],
	"orange" => [1.0, 0.55, 0.1],
	"magenta" => [1.0, 0.3, 0.95],
	"light_blue" => [0.35, 0.75, 1.0],
	"yellow" => [1.0, 0.92, 0.25],
	"lime" => [0.55, 1.0, 0.25],
	"pink" => [1.0, 0.55, 0.78],
	"gray" => [0.6, 0.6, 0.66],
	"light_gray" => [0.82, 0.82, 0.88],
	"cyan" => [0.1, 0.92, 0.92],
	"purple" => [0.72, 0.32, 1.0],
	"blue" => [0.28, 0.42, 1.0],
	"brown" => [0.72, 0.45, 0.22],
	"green" => [0.3, 0.8, 0.22],
	"red" => [1.0, 0.18, 0.15],
	"black" => [0.04, 0.04, 0.06],
];

/**
 * Half the size of the box each effect spawns its sparkles in. Each effect covers a 2 x 2 block patch of the wall.
 * x: walls facing X (the east and west edges), z: walls facing Z, r: round borders (the wall curves).
 */
const SHAPES = [
	"x" => [0.08, 1.0, 1.0],
	"z" => [1.0, 1.0, 0.08],
	"r" => [0.7, 1.0, 0.7],
];

function writeFile(string $path, string $contents) : void{
	$dir = dirname($path);
	if(!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)){
		throw new RuntimeException("Could not create $dir");
	}
	if(file_put_contents($path, $contents) === false){
		throw new RuntimeException("Could not write $path");
	}
}

/**
 * @param float[] $rgb
 */
function particleJson(string $color, array $rgb, string $axis) : string{
	$identifier = "border:glare_{$color}_{$axis}";
	//additive blending makes the particles glow, but black can't be added, so it is drawn normally
	$material = $color === "black" ? "particles_blend" : "particles_add";
	//pop in and out smoothly (math.sin uses degrees) and twinkle while alive
	$life = "variable.particle_age / variable.particle_lifetime";
	$size = "(0.1 + variable.particle_random_2 * 0.16) * math.sin($life * 180) * (0.8 + 0.2 * math.sin(variable.particle_age * 900 + variable.particle_random_3 * 360))";
	$effect = [
		"format_version" => "1.10.0",
		"particle_effect" => [
			"description" => [
				"identifier" => $identifier,
				"basic_render_parameters" => [
					"material" => $material,
					"texture" => TEXTURE
				]
			],
			"components" => [
				"minecraft:emitter_rate_instant" => ["num_particles" => $axis === "r" ? 5 : 6],
				"minecraft:emitter_lifetime_once" => ["active_time" => 0.05],
				"minecraft:emitter_shape_box" => [
					"offset" => [0, 0, 0],
					"half_dimensions" => SHAPES[$axis],
					"direction" => [0, 1, 0]
				],
				"minecraft:particle_initial_speed" => "0.05 + variable.particle_random_1 * 0.15",
				"minecraft:particle_lifetime_expression" => ["max_lifetime" => "0.8 + variable.particle_random_1 * 0.7"],
				"minecraft:particle_motion_dynamic" => [
					"linear_acceleration" => [0, 0.25, 0],
					"linear_drag_coefficient" => 1.5
				],
				"minecraft:particle_appearance_billboard" => [
					"size" => [$size, $size],
					"facing_camera_mode" => "rotate_xyz",
					"uv" => [
						"texture_width" => 64,
						"texture_height" => 32,
						//about one in four is a star-shaped sparkle, the rest are soft glows
						"uv" => ["math.floor(variable.particle_random_4 * 1.33) * 32", 0],
						"uv_size" => [32, 32]
					]
				],
				"minecraft:particle_appearance_tinting" => [
					"color" => [$rgb[0], $rgb[1], $rgb[2], "math.clamp(math.sin($life * 180) * 1.4, 0, 1)"]
				]
			]
		]
	];
	return json_encode($effect, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
}

/**
 * A 64 x 32 white texture: a soft round glow on the left and a four-pointed star on the right.
 * The particles tint it with their colour.
 */
function glareTexture() : string{
	$width = 64;
	$height = 32;
	$raw = "";
	for($y = 0; $y < $height; ++$y){
		$raw .= "\x00"; //no PNG filter
		for($x = 0; $x < $width; ++$x){
			$star = $x >= 32;
			$u = (($x % 32) + 0.5 - 16) / 16;
			$v = ($y + 0.5 - 16) / 16;
			$distance = sqrt($u * $u + $v * $v);
			if(!$star){
				$glow = max(0.0, 1 - $distance) ** 2;
				$core = exp(-$distance * $distance * 18);
				$intensity = $glow * 0.75 + $core * 0.6;
			}else{
				$core = exp(-$distance * $distance * 26);
				$rays = exp(-$v * $v * 220) * max(0.0, 1 - abs($u)) ** 1.6 + exp(-$u * $u * 220) * max(0.0, 1 - abs($v)) ** 1.6;
				$d1 = ($u + $v) / M_SQRT2;
				$d2 = ($u - $v) / M_SQRT2;
				$diagonals = exp(-$d2 * $d2 * 300) * max(0.0, 1 - abs($d1) * 1.6) ** 2 + exp(-$d1 * $d1 * 300) * max(0.0, 1 - abs($d2) * 1.6) ** 2;
				$intensity = $core + $rays + $diagonals * 0.35;
			}
			$intensity = min(1.0, max(0.0, $intensity));
			$alpha = (int) round($intensity * 255);
			$light = (int) round(sqrt($intensity) * 255);
			$raw .= chr($light) . chr($light) . chr($light) . chr($alpha);
		}
	}
	$chunk = static function(string $type, string $data) : string{
		return pack("N", strlen($data)) . $type . $data . pack("N", crc32($type . $data));
	};
	$compressed = gzcompress($raw, 9);
	if($compressed === false){
		throw new RuntimeException("Could not compress the texture");
	}
	return "\x89PNG\r\n\x1a\n" .
		$chunk("IHDR", pack("NNCCCCC", $width, $height, 8, 6, 0, 0, 0)) .
		$chunk("IDAT", $compressed) .
		$chunk("IEND", "");
}

//generate the particles and texture
foreach(glob(PACK_DIR . "/particles/*.json") ?: [] as $old){
	unlink($old);
}
$count = 0;
foreach(COLORS as $color => $rgb){
	foreach(array_keys(SHAPES) as $axis){
		writeFile(PACK_DIR . "/particles/border_glare_{$color}_{$axis}.json", particleJson($color, $rgb, $axis));
		++$count;
	}
}
writeFile(PACK_DIR . "/" . TEXTURE . ".png", glareTexture());

//zip the pack
$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PACK_DIR, FilesystemIterator::SKIP_DOTS));
foreach($iterator as $file){
	/** @var SplFileInfo $file */
	$relative = str_replace("\\", "/", substr($file->getPathname(), strlen(PACK_DIR) + 1));
	$files[$relative] = $file->getPathname();
}
ksort($files);

@unlink(OUTPUT);
$zip = new ZipArchive();
if($zip->open(OUTPUT, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true){
	throw new RuntimeException("Could not create " . OUTPUT);
}
foreach($files as $name => $path){
	$zip->addFile($path, $name);
	$zip->setMtimeName($name, ZIP_TIME);
}
$zip->close();

echo "Generated $count particle effects and built " . realpath(OUTPUT) . " (" . count($files) . " files)\n";
