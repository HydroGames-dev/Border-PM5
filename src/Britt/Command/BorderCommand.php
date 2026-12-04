<?php

declare(strict_types=1);

namespace Britt\Command;

use Britt\Border\Border;
use Britt\Border\WallBlockParser;
use Britt\Form\BorderForms;
use Britt\Main;
use Britt\Util\Format;
use Britt\Util\Parse;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginOwned;
use pocketmine\utils\ConfigLoadException;
use pocketmine\utils\TextFormat as TF;
use function array_shift;
use function count;
use function implode;
use function strtolower;

final class BorderCommand extends Command implements PluginOwned{

	/**
	 * Sub-command => [usage, description, admin only]
	 * @phpstan-var array<string, array{string, string, bool}>
	 */
	private const HELP = [
		"menu" => ["", "Open the border menu", false],
		"info" => ["[world]", "Show a border's details", false],
		"list" => ["", "List every border", false],
		"create" => ["[world] [radius]", "Add a border to a world", true],
		"edit" => ["[world]", "Edit a border in a menu", true],
		"radius" => ["<radius> [world]", "Change the size right away", true],
		"resize" => ["<radius> <time> [world]", "Shrink/grow over time, e.g. 5m", true],
		"stop" => ["[world]", "Stop a timed resize", true],
		"center" => ["[<x> <z>] [world]", "Move the centre (default: you)", true],
		"wall" => ["<block> [colour] [world]", "Change the wall block", true],
		"toggle" => ["[world]", "Enable or disable a border", true],
		"tp" => ["[world]", "Teleport to a border's centre", true],
		"delete" => ["<world>", "Remove a border", true],
		"reload" => ["", "Reload config.yml and borders.yml", true],
	];

	private readonly BorderForms $forms;

	public function __construct(private readonly Main $plugin){
		parent::__construct("border", "Manage world borders", "/border help", ["bd", "worldborder"]);
		$this->setPermissions([Main::PERMISSION_VIEW, Main::PERMISSION_ADMIN]);
		$this->forms = new BorderForms($plugin);
	}

	public function getOwningPlugin() : Plugin{
		return $this->plugin;
	}

	/**
	 * @param string[] $args
	 */
	public function execute(CommandSender $sender, string $commandLabel, array $args) : bool{
		if(!$this->testPermission($sender)){
			return true;
		}
		$subCommand = strtolower(array_shift($args) ?? "");
		$admin = $sender->hasPermission(Main::PERMISSION_ADMIN);
		$adminOnly = match($subCommand){
			"create", "add", "edit", "radius", "set", "size", "resize", "shrink", "grow", "stop",
			"center", "centre", "wall", "toggle", "enable", "on", "disable", "off", "tp", "teleport",
			"delete", "remove", "reload" => true,
			default => false
		};
		if($adminOnly && !$admin){
			$this->error($sender, "You don't have permission to do that.");
			return true;
		}

		switch($subCommand){
			case "":
			case "menu":
			case "ui":
				if($sender instanceof Player){
					$this->forms->sendMainMenu($sender);
				}else{
					$this->sendHelp($sender, $commandLabel);
				}
				break;
			case "help":
			case "?":
				$this->sendHelp($sender, $commandLabel);
				break;
			case "info":
			case "view":
				$border = $this->findBorder($sender, $args[0] ?? null);
				if($border !== null){
					if($sender instanceof Player){
						$this->forms->sendInfo($sender, $border->getWorldName());
					}else{
						$sender->sendMessage(TF::GOLD . "--- " . TF::WHITE . "Border of " . $border->getWorldName() . TF::GOLD . " ---");
						foreach(Format::describe($border) as $line){
							$sender->sendMessage($line);
						}
					}
				}
				break;
			case "list":
				$this->sendList($sender);
				break;
			case "edit":
				if(!$sender instanceof Player){
					$this->error($sender, "Use /$commandLabel radius, center, wall or toggle from the console.");
					break;
				}
				$this->forms->sendEdit($sender, $this->worldName($sender, $args[0] ?? null));
				break;
			case "create":
			case "add":
				$this->create($sender, $args);
				break;
			case "radius":
			case "set":
			case "size":
				$this->setRadius($sender, $commandLabel, $args);
				break;
			case "resize":
			case "shrink":
			case "grow":
				$this->resize($sender, $commandLabel, $args);
				break;
			case "stop":
				$border = $this->findBorder($sender, $args[0] ?? null);
				if($border !== null){
					if(!$border->isResizing()){
						$this->error($sender, "The border of " . TF::WHITE . $border->getWorldName() . TF::RED . " isn't resizing.");
						break;
					}
					$border->cancelResize();
					$this->saveAndConfirm($sender, "Stopped resizing. The border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " stays " . TF::WHITE . Format::size($border) . TF::GREEN . ".");
				}
				break;
			case "center":
			case "centre":
				$this->setCenter($sender, $commandLabel, $args);
				break;
			case "wall":
				$this->setWall($sender, $commandLabel, $args);
				break;
			case "toggle":
			case "enable":
			case "on":
			case "disable":
			case "off":
				$border = $this->findBorder($sender, $args[0] ?? null);
				if($border !== null){
					$border->setEnabled(match($subCommand){
						"enable", "on" => true,
						"disable", "off" => false,
						default => !$border->isEnabled()
					});
					$this->saveAndConfirm($sender, "The border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " is now " . ($border->isEnabled() ? "enabled" : TF::RED . "disabled") . TF::GREEN . ".");
				}
				break;
			case "tp":
			case "teleport":
				if(!$sender instanceof Player){
					$this->error($sender, "Only players can teleport.");
					break;
				}
				$border = $this->findBorder($sender, $args[0] ?? null);
				if($border === null){
					break;
				}
				$world = $border->getWorld();
				if($world === null){
					$this->error($sender, "The world " . TF::WHITE . $border->getWorldName() . TF::RED . " isn't loaded.");
					break;
				}
				$sender->teleport($this->plugin->getBorderGuard()->getCenterLocation($border, $world));
				$this->success($sender, "Teleported to the centre of the border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . ".");
				break;
			case "delete":
			case "remove":
				if(!isset($args[0])){
					$this->error($sender, "Usage: /$commandLabel delete <world> " . TF::GRAY . "(the world name is required to avoid accidents)");
					break;
				}
				if(!$this->plugin->getBorderManager()->removeBorder($args[0])){
					$this->error($sender, "There is no border in " . TF::WHITE . $args[0] . TF::RED . ".");
					break;
				}
				$this->saveAndConfirm($sender, "Deleted the border of " . TF::WHITE . $args[0] . TF::GREEN . ".");
				break;
			case "reload":
				try{
					$this->plugin->reload();
				}catch(ConfigLoadException $e){
					$this->error($sender, "Could not reload: " . TF::WHITE . $e->getMessage());
					$this->error($sender, "Fix the file and try again. The current settings and borders are still in use.");
					break;
				}
				$this->success($sender, "Reloaded config.yml and borders.yml.");
				break;
			default:
				$this->error($sender, "Unknown sub-command \"$subCommand\". Use " . TF::WHITE . "/$commandLabel help" . TF::RED . " to see them all.");
		}
		return true;
	}

	private function message(CommandSender $sender, string $message) : void{
		$sender->sendMessage($this->plugin->getSettings()->prefix . $message);
	}

	private function success(CommandSender $sender, string $message) : void{
		$this->message($sender, TF::GREEN . $message);
	}

	private function error(CommandSender $sender, string $message) : void{
		$this->message($sender, TF::RED . $message);
	}

	private function saveAndConfirm(CommandSender $sender, string $message) : void{
		$this->plugin->getBorderManager()->save();
		$this->success($sender, $message);
	}

	private function sendHelp(CommandSender $sender, string $label) : void{
		$admin = $sender->hasPermission(Main::PERMISSION_ADMIN);
		$sender->sendMessage(TF::GOLD . "--- " . TF::DARK_RED . TF::BOLD . "World " . TF::WHITE . "Border" . TF::RESET . TF::GOLD . " help ---");
		foreach(self::HELP as $name => [$usage, $description, $adminOnly]){
			if($adminOnly && !$admin){
				continue;
			}
			if($name === "menu" && !$sender instanceof Player){
				continue;
			}
			$sender->sendMessage(TF::YELLOW . "/$label" . ($name === "menu" ? "" : " $name") . ($usage !== "" ? " " . TF::GRAY . $usage : "") . TF::DARK_GRAY . " - " . TF::WHITE . $description);
		}
		if(!$sender instanceof Player){
			$sender->sendMessage(TF::GRAY . "From the console, [world] defaults to the server's default world.");
		}
	}

	private function sendList(CommandSender $sender) : void{
		$borders = $this->plugin->getBorderManager()->getBorders();
		if(count($borders) === 0){
			$this->message($sender, TF::GRAY . "No world has a border yet.");
			return;
		}
		$sender->sendMessage(TF::GOLD . "--- " . TF::WHITE . count($borders) . " border" . (count($borders) === 1 ? "" : "s") . TF::GOLD . " ---");
		foreach($borders as $border){
			$sender->sendMessage(
				($border->isEnabled() ? TF::GREEN . "● " : TF::RED . "○ ") . TF::WHITE . $border->getWorldName() . TF::GRAY . ": " .
				Format::size($border) . " at X " . $border->getCenterX() . ", Z " . $border->getCenterZ() .
				($border->isResizing() ? TF::YELLOW . " (resizing to " . Format::targetSize($border) . ")" : "") .
				($border->getWorld() === null ? TF::DARK_GRAY . " (not loaded)" : "")
			);
		}
	}

	/**
	 * Returns the given world name, or the sender's world (the default world for the console).
	 */
	private function worldName(CommandSender $sender, ?string $worldName) : string{
		if($worldName !== null && $worldName !== ""){
			return $worldName;
		}
		if($sender instanceof Player){
			return $sender->getWorld()->getFolderName();
		}
		return $this->plugin->getServer()->getWorldManager()->getDefaultWorld()?->getFolderName() ?? "world";
	}

	private function findBorder(CommandSender $sender, ?string $worldName) : ?Border{
		$worldName = $this->worldName($sender, $worldName);
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border === null){
			$this->error($sender, "There is no border in " . TF::WHITE . $worldName . TF::RED . ". Create one with " . TF::WHITE . "/border create $worldName" . TF::RED . ".");
		}
		return $border;
	}

	private function parseRadius(CommandSender $sender, string $value) : ?int{
		$radius = Parse::int($value);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->error($sender, "The radius must be a whole number from " . Border::MIN_RADIUS . " to " . Format::number(Border::MAX_RADIUS, 0) . ".");
			return null;
		}
		return $radius;
	}

	/**
	 * @param string[] $args
	 */
	private function create(CommandSender $sender, array $args) : void{
		//"/border create 100" creates a border of radius 100 in the sender's world
		if(count($args) === 1 && Parse::int($args[0]) !== null){
			$args = [null, $args[0]];
		}
		$worldName = $this->worldName($sender, $args[0] ?? null);
		$manager = $this->plugin->getBorderManager();
		if($manager->hasBorder($worldName)){
			$this->error($sender, TF::WHITE . $worldName . TF::RED . " already has a border. Use " . TF::WHITE . "/border edit" . TF::RED . " or " . TF::WHITE . "/border radius" . TF::RED . " to change it.");
			return;
		}
		$worldManager = $this->plugin->getServer()->getWorldManager();
		if($worldManager->getWorldByName($worldName) === null){
			if(!$worldManager->isWorldGenerated($worldName)){
				$this->error($sender, "There is no world called " . TF::WHITE . $worldName . TF::RED . ". Use the world's folder name.");
				return;
			}
			$worldManager->loadWorld($worldName); //to use its spawn point as the centre
		}
		$radius = null;
		if(isset($args[1])){
			$radius = $this->parseRadius($sender, $args[1]);
			if($radius === null){
				return;
			}
		}
		$border = $manager->createBorder($worldName, $radius);
		$this->saveAndConfirm($sender, "Created a " . TF::WHITE . Format::size($border) . TF::GREEN . " border in " . TF::WHITE . $worldName . TF::GREEN . " centred on X " . $border->getCenterX() . ", Z " . $border->getCenterZ() . ".");
	}

	/**
	 * @param string[] $args
	 */
	private function setRadius(CommandSender $sender, string $label, array $args) : void{
		if(!isset($args[0])){
			$this->error($sender, "Usage: /$label radius <radius> [world]");
			return;
		}
		$radius = $this->parseRadius($sender, $args[0]);
		$border = $radius !== null ? $this->findBorder($sender, $args[1] ?? null) : null;
		if($radius === null || $border === null){
			return;
		}
		$border->setRadius($radius);
		$this->saveAndConfirm($sender, "The border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " is now " . TF::WHITE . Format::size($border) . TF::GREEN . ".");
	}

	/**
	 * @param string[] $args
	 */
	private function resize(CommandSender $sender, string $label, array $args) : void{
		if(count($args) < 2){
			$this->error($sender, "Usage: /$label resize <radius> <time> [world] " . TF::GRAY . "(time like 90s, 5m or 1h30m)");
			return;
		}
		$radius = $this->parseRadius($sender, $args[0]);
		if($radius === null){
			return;
		}
		$seconds = Parse::duration($args[1]);
		if($seconds === null || $seconds > 86400){
			$this->error($sender, "The time must be up to 24 hours, like 90s, 5m or 1h30m.");
			return;
		}
		$border = $this->findBorder($sender, $args[2] ?? null);
		if($border === null){
			return;
		}
		$border->resizeTo($radius, $seconds * 20);
		$this->saveAndConfirm($sender, $seconds > 0 ?
			"The border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " is resizing to " . TF::WHITE . Format::targetSize($border) . TF::GREEN . " over " . Format::duration($seconds) . "." :
			"The border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " is now " . TF::WHITE . Format::size($border) . TF::GREEN . "."
		);
	}

	/**
	 * @param string[] $args
	 */
	private function setCenter(CommandSender $sender, string $label, array $args) : void{
		$x = isset($args[0]) ? Parse::int($args[0]) : null;
		$z = isset($args[1]) ? Parse::int($args[1]) : null;
		if($x !== null && $z !== null){
			$worldName = $args[2] ?? null;
		}elseif(count($args) <= 1 && $sender instanceof Player){
			$worldName = $args[0] ?? null;
			if($worldName !== null && $worldName !== $sender->getWorld()->getFolderName()){
				$this->error($sender, "To use your position, you must be in " . TF::WHITE . $worldName . TF::RED . ". Or use /$label center <x> <z> $worldName");
				return;
			}
			$x = $sender->getPosition()->getFloorX();
			$z = $sender->getPosition()->getFloorZ();
		}else{
			$this->error($sender, "Usage: /$label center <x> <z> [world]" . ($sender instanceof Player ? TF::GRAY . " (or no coordinates to use your position)" : ""));
			return;
		}
		$border = $this->findBorder($sender, $worldName);
		if($border === null){
			return;
		}
		try{
			$border->setCenter($x, $z);
		}catch(\InvalidArgumentException $e){
			$this->error($sender, $e->getMessage());
			return;
		}
		$this->saveAndConfirm($sender, "The border of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " is now centred on X $x, Z $z.");
	}

	/**
	 * @param string[] $args
	 */
	private function setWall(CommandSender $sender, string $label, array $args) : void{
		if(!isset($args[0])){
			$this->error($sender, "Usage: /$label wall <block> [colour] [world] " . TF::GRAY . "(e.g. /$label wall stained_glass blue)");
			$this->message($sender, TF::GRAY . "Colours: " . implode(", ", WallBlockParser::getColorNames()));
			return;
		}
		$block = $args[0];
		$color = WallBlockParser::NO_COLOR;
		$worldName = null;
		if(isset($args[1])){
			if(WallBlockParser::isValidColor($args[1])){
				$color = $args[1];
				$worldName = $args[2] ?? null;
			}else{
				$worldName = $args[1];
			}
		}
		$border = $this->findBorder($sender, $worldName);
		if($border === null){
			return;
		}
		try{
			$border->setWallBlock($block, $color);
		}catch(\InvalidArgumentException $e){
			$this->error($sender, $e->getMessage() . ". Try stained_glass, glass or barrier.");
			return;
		}
		$this->saveAndConfirm($sender, "The wall of " . TF::WHITE . $border->getWorldName() . TF::GREEN . " is now " . TF::WHITE . Format::wallBlock($border) . TF::GREEN . ".");
	}
}
