<?php

declare(strict_types=1);

namespace Britt\Command;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Border\ScheduleStep;
use Britt\Border\WallBlockParser;
use Britt\Form\BorderForms;
use Britt\Main;
use Britt\Pregen\Pregenerator;
use Britt\Util\Format;
use Britt\Util\Parse;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginOwned;
use pocketmine\utils\ConfigLoadException;
use function array_shift;
use function count;
use function implode;
use function intdiv;
use function strtolower;

final class BorderCommand extends Command implements PluginOwned{

	/** Longest time accepted for resizes and schedule waits, in seconds. */
	public const MAX_SECONDS = 86400;

	/**
	 * Sub-command => [usage, admin only]. Descriptions are the help.<sub-command> messages.
	 * @phpstan-var array<string, array{string, bool}>
	 */
	private const HELP = [
		"menu" => ["", false],
		"info" => ["[world]", false],
		"list" => ["", false],
		"create" => ["[world] [radius] [square|circle]", true],
		"edit" => ["[world]", true],
		"radius" => ["<radius> [world]", true],
		"resize" => ["<radius> <time> [world]", true],
		"stop" => ["[world]", true],
		"center" => ["[<x> <z>] [world]", true],
		"shape" => ["<square|circle> [world]", true],
		"wall" => ["<block> [colour] [world]", true],
		"toggle" => ["[world]", true],
		"schedule" => ["[add <wait> <radius> <time> | remove <number> | clear] [world]", true],
		"start" => ["[world]", true],
		"pregen" => ["[stop] [world]", true],
		"tp" => ["[world]", true],
		"delete" => ["<world>", true],
		"reload" => ["", true],
	];

	private readonly BorderForms $forms;

	public function __construct(private readonly Main $plugin){
		parent::__construct("border", $plugin->getLang()->tr(null, "command.description"), "/border help", ["bd", "worldborder"]);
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
		$adminOnly = match($subCommand){
			"", "menu", "ui", "help", "?", "info", "view", "list" => false,
			default => true
		};
		if($adminOnly && !$sender->hasPermission(Main::PERMISSION_ADMIN)){
			$this->send($sender, "no-permission");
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
				$this->info($sender, $args);
				break;
			case "list":
				$this->sendList($sender);
				break;
			case "edit":
				if(!$sender instanceof Player){
					$this->send($sender, "edit.console", ["label" => $commandLabel]);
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
				$this->stop($sender, $args);
				break;
			case "center":
			case "centre":
				$this->setCenter($sender, $commandLabel, $args);
				break;
			case "shape":
				$this->setShape($sender, $commandLabel, $args);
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
					$this->save();
					$this->send($sender, $border->isEnabled() ? "toggle.enabled" : "toggle.disabled", ["world" => $border->getWorldName()]);
				}
				break;
			case "schedule":
			case "schedules":
				$this->schedule($sender, $commandLabel, $args);
				break;
			case "start":
				$this->start($sender, $commandLabel, $args);
				break;
			case "pregen":
			case "pregenerate":
			case "fill":
				$this->pregen($sender, $commandLabel, $args);
				break;
			case "tp":
			case "teleport":
				$this->teleport($sender, $args);
				break;
			case "delete":
			case "remove":
				if(!isset($args[0])){
					$this->send($sender, "delete.need-world", ["label" => $commandLabel]);
					break;
				}
				$border = $this->plugin->getBorderManager()->getBorder($args[0]);
				if($border === null){
					$this->send($sender, "no-border", ["world" => $args[0]]);
					break;
				}
				$this->plugin->getBorderManager()->removeBorder($border->getWorldName());
				$this->save();
				$this->send($sender, "delete.done", ["world" => $border->getWorldName()]);
				break;
			case "reload":
				try{
					$this->plugin->reload();
				}catch(ConfigLoadException $e){
					$this->send($sender, "reload.failed", ["error" => $e->getMessage()]);
					$this->send($sender, "reload.failed-hint");
					break;
				}
				$this->send($sender, "reload.done");
				break;
			default:
				$this->send($sender, "command.unknown", ["command" => $subCommand, "label" => $commandLabel]);
		}
		return true;
	}

	/**
	 * Sends a message from the language file, with the prefix from config.yml. Empty messages aren't sent.
	 *
	 * @param array<string, string|int|float> $params
	 */
	private function send(CommandSender $sender, string $key, array $params = []) : void{
		$message = $this->plugin->getLang()->tr($sender, $key, $params);
		if($message !== ""){
			$sender->sendMessage($this->plugin->getSettings()->prefix . $message);
		}
	}

	private function usage(CommandSender $sender, string $label, string $subCommand) : void{
		$this->send($sender, "usage", ["label" => $label, "usage" => $subCommand . " " . (self::HELP[$subCommand][0] ?? "")]);
	}

	private function save() : void{
		$this->plugin->getBorderManager()->save();
	}

	private function sendHelp(CommandSender $sender, string $label) : void{
		$lang = $this->plugin->getLang();
		$admin = $sender->hasPermission(Main::PERMISSION_ADMIN);
		$sender->sendMessage($lang->tr($sender, "help.header"));
		foreach(self::HELP as $name => [$usage, $adminOnly]){
			if(($adminOnly && !$admin) || ($name === "menu" && !$sender instanceof Player)){
				continue;
			}
			$sender->sendMessage($lang->tr($sender, "help.line", [
				"label" => $label,
				"command" => $name === "menu" ? "" : " " . $name,
				"usage" => $usage !== "" ? " " . $usage : "",
				"description" => $lang->tr($sender, "help." . $name)
			]));
		}
		if(!$sender instanceof Player){
			$sender->sendMessage($lang->tr($sender, "help.console"));
		}
	}

	/**
	 * @param string[] $args
	 */
	private function info(CommandSender $sender, array $args) : void{
		$border = $this->findBorder($sender, $args[0] ?? null);
		if($border === null){
			return;
		}
		if($sender instanceof Player){
			$this->forms->sendInfo($sender, $border->getWorldName());
			return;
		}
		$lang = $this->plugin->getLang();
		$sender->sendMessage($lang->tr($sender, "info.header", ["world" => $border->getWorldName()]));
		foreach(Format::describe($border, $lang, $sender) as $line){
			$sender->sendMessage($line);
		}
	}

	private function sendList(CommandSender $sender) : void{
		$borders = $this->plugin->getBorderManager()->getBorders();
		if(count($borders) === 0){
			$this->send($sender, "list.empty");
			return;
		}
		$lang = $this->plugin->getLang();
		$sender->sendMessage($lang->tr($sender, "list.header", ["count" => count($borders)]));
		foreach($borders as $border){
			$params = Format::placeholders($border, $lang, $sender);
			$notes = "";
			if($border->isResizing()){
				$notes .= $lang->tr($sender, "list.resizing", $params);
			}
			if($border->isScheduleRunning()){
				$notes .= $lang->tr($sender, "list.schedule", $params);
			}
			if($border->getWorld() === null){
				$notes .= $lang->tr($sender, "list.not-loaded", $params);
			}
			$sender->sendMessage($lang->tr($sender, "list.entry", [
				"status" => $lang->tr($sender, $border->isEnabled() ? "list.enabled" : "list.disabled"),
				"x" => $border->getCenterX(),
				"z" => $border->getCenterZ(),
				"notes" => $notes
			] + $params));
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
			$this->send($sender, "no-border", ["world" => $worldName]);
		}
		return $border;
	}

	private function parseRadius(CommandSender $sender, string $value) : ?int{
		$radius = Parse::int($value);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->send($sender, "radius-invalid", ["min" => Border::MIN_RADIUS, "max" => Format::number(Border::MAX_RADIUS, 0)]);
			return null;
		}
		return $radius;
	}

	/**
	 * Parses a time like "90s" or "5m" into seconds, up to 24 hours.
	 */
	private function parseTime(CommandSender $sender, string $value) : ?int{
		$seconds = Parse::duration($value);
		if($seconds === null || $seconds > self::MAX_SECONDS){
			$this->send($sender, "time-invalid");
			return null;
		}
		return $seconds;
	}

	/**
	 * @param string[] $args
	 */
	private function create(CommandSender $sender, array $args) : void{
		//the shape can be given last, and "/border create 100" creates a border of radius 100 in the sender's world
		$shape = null;
		if(count($args) > 0){
			$shape = BorderShape::fromName($args[count($args) - 1]);
			if($shape !== null){
				unset($args[count($args) - 1]);
			}
		}
		if(count($args) === 1 && Parse::int($args[0]) !== null){
			$args = [1 => $args[0]];
		}
		$worldName = $this->worldName($sender, $args[0] ?? null);
		$manager = $this->plugin->getBorderManager();
		if($manager->hasBorder($worldName)){
			$this->send($sender, "create.exists", ["world" => $worldName]);
			return;
		}
		$worldManager = $this->plugin->getServer()->getWorldManager();
		if($worldManager->getWorldByName($worldName) === null){
			if(!$worldManager->isWorldGenerated($worldName)){
				$this->send($sender, "create.no-world", ["world" => $worldName]);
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
		$border = $manager->createBorder($worldName, $radius, shape: $shape);
		$this->save();
		$this->send($sender, "create.done", [
			"size" => Format::size($border, $this->plugin->getLang(), $sender),
			"world" => $worldName,
			"x" => $border->getCenterX(),
			"z" => $border->getCenterZ()
		]);
	}

	/**
	 * @param string[] $args
	 */
	private function setRadius(CommandSender $sender, string $label, array $args) : void{
		if(!isset($args[0])){
			$this->usage($sender, $label, "radius");
			return;
		}
		$radius = $this->parseRadius($sender, $args[0]);
		$border = $radius !== null ? $this->findBorder($sender, $args[1] ?? null) : null;
		if($radius === null || $border === null){
			return;
		}
		$border->setRadius($radius);
		$this->save();
		$this->send($sender, "radius.done", Format::placeholders($border, $this->plugin->getLang(), $sender));
	}

	/**
	 * @param string[] $args
	 */
	private function resize(CommandSender $sender, string $label, array $args) : void{
		if(count($args) < 2){
			$this->usage($sender, $label, "resize");
			return;
		}
		$radius = $this->parseRadius($sender, $args[0]);
		$seconds = $radius !== null ? $this->parseTime($sender, $args[1]) : null;
		$border = $seconds !== null ? $this->findBorder($sender, $args[2] ?? null) : null;
		if($radius === null || $seconds === null || $border === null){
			return;
		}
		$border->resizeTo($radius, $seconds * 20);
		$this->save();
		$params = Format::placeholders($border, $this->plugin->getLang(), $sender);
		$params["time"] = Format::duration($seconds);
		$this->send($sender, $seconds > 0 ? "resize-command.done" : "radius.done", $params);
	}

	/**
	 * @param string[] $args
	 */
	private function stop(CommandSender $sender, array $args) : void{
		$border = $this->findBorder($sender, $args[0] ?? null);
		if($border === null){
			return;
		}
		if(!$border->isResizing() && !$border->isScheduleRunning()){
			$this->send($sender, "stop.nothing", ["world" => $border->getWorldName()]);
			return;
		}
		$border->update(function(Border $border) : void{
			$border->stopSchedule();
			$border->cancelResize();
		});
		$this->save();
		$this->send($sender, "stop.done", Format::placeholders($border, $this->plugin->getLang(), $sender));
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
				$this->send($sender, "center.need-world", ["world" => $worldName, "label" => $label]);
				return;
			}
			$x = $sender->getPosition()->getFloorX();
			$z = $sender->getPosition()->getFloorZ();
		}else{
			$this->usage($sender, $label, "center");
			return;
		}
		$border = $this->findBorder($sender, $worldName);
		if($border === null){
			return;
		}
		try{
			$border->setCenter($x, $z);
		}catch(\InvalidArgumentException){
			$this->send($sender, "center-invalid");
			return;
		}
		$this->save();
		$this->send($sender, "center.done", ["world" => $border->getWorldName(), "x" => $x, "z" => $z]);
	}

	/**
	 * @param string[] $args
	 */
	private function setShape(CommandSender $sender, string $label, array $args) : void{
		if(!isset($args[0])){
			$this->usage($sender, $label, "shape");
			return;
		}
		$shape = BorderShape::fromName($args[0]);
		if($shape === null){
			$this->send($sender, "shape-invalid");
			return;
		}
		$border = $this->findBorder($sender, $args[1] ?? null);
		if($border === null){
			return;
		}
		$border->setShape($shape);
		$this->save();
		$this->send($sender, "shape-command.done", [
			"world" => $border->getWorldName(),
			"shape" => Format::shape($shape, $this->plugin->getLang(), $sender)
		]);
	}

	/**
	 * @param string[] $args
	 */
	private function setWall(CommandSender $sender, string $label, array $args) : void{
		if(!isset($args[0])){
			$this->usage($sender, $label, "wall");
			$this->send($sender, "wall.colours", ["colours" => implode(", ", WallBlockParser::getColorNames())]);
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
			$this->send($sender, "block-invalid", ["error" => $e->getMessage()]);
			return;
		}
		$this->save();
		$this->send($sender, "wall.done", ["world" => $border->getWorldName(), "block" => Format::wallBlock($border)]);
	}

	/**
	 * @param string[] $args
	 */
	private function schedule(CommandSender $sender, string $label, array $args) : void{
		$action = strtolower($args[0] ?? "");
		switch($action){
			case "add":
				if(count($args) < 4){
					$this->usage($sender, $label, "schedule");
					$this->send($sender, "schedule-command.help", ["label" => $label]);
					return;
				}
				$wait = $this->parseTime($sender, $args[1]);
				$radius = $wait !== null ? $this->parseRadius($sender, $args[2]) : null;
				$time = $radius !== null ? $this->parseTime($sender, $args[3]) : null;
				$border = $time !== null ? $this->findBorder($sender, $args[4] ?? null) : null;
				if($wait === null || $radius === null || $time === null || $border === null){
					return;
				}
				$border->addScheduleStep(new ScheduleStep($wait * 20, $radius, $time * 20));
				$this->save();
				$this->send($sender, "schedule-command.added", [
					"number" => count($border->getSchedule()),
					"world" => $border->getWorldName(),
					"wait" => Format::duration($wait),
					"size" => Format::sizeOf($border->getShape(), $radius, $this->plugin->getLang(), $sender),
					"time" => Format::duration($time)
				]);
				return;
			case "remove":
			case "delete":
				if(!isset($args[1])){
					$this->usage($sender, $label, "schedule");
					return;
				}
				$number = Parse::int($args[1]);
				if($number === null){
					$this->send($sender, "number-invalid", ["value" => $args[1]]);
					return;
				}
				$border = $this->findBorder($sender, $args[2] ?? null);
				if($border === null){
					return;
				}
				if(!$border->removeScheduleStep($number - 1)){
					$this->send($sender, "schedule-command.no-step", ["number" => $number]);
					return;
				}
				$this->save();
				$this->send($sender, "schedule-command.removed", ["number" => $number, "world" => $border->getWorldName()]);
				return;
			case "clear":
				$border = $this->findBorder($sender, $args[1] ?? null);
				if($border === null){
					return;
				}
				$border->update(function(Border $border) : void{
					$border->stopSchedule();
					$border->setSchedule([]);
				});
				$this->save();
				$this->send($sender, "schedule-command.cleared", ["world" => $border->getWorldName()]);
				return;
			case "list":
				$this->sendSchedule($sender, $label, $args[1] ?? null);
				return;
			default:
				$this->sendSchedule($sender, $label, $args[0] ?? null);
		}
	}

	private function sendSchedule(CommandSender $sender, string $label, ?string $worldName) : void{
		$border = $this->findBorder($sender, $worldName);
		if($border === null){
			return;
		}
		$lang = $this->plugin->getLang();
		$steps = $border->getSchedule();
		if(count($steps) === 0){
			$this->send($sender, "schedule-command.empty", ["world" => $border->getWorldName(), "label" => $label]);
			return;
		}
		$sender->sendMessage($lang->tr($sender, "schedule-command.header", ["world" => $border->getWorldName()]));
		$started = $border->getScheduleStepsStarted();
		foreach($steps as $index => $step){
			$sender->sendMessage($lang->tr($sender, $index < $started ? "schedule-command.step-done" : "schedule-command.step", [
				"number" => $index + 1,
				"wait" => Format::duration(intdiv($step->waitTicks, 20)),
				"size" => Format::sizeOf($border->getShape(), $step->radius, $lang, $sender),
				"time" => Format::duration(intdiv($step->durationTicks, 20))
			]));
		}
		$wait = $border->getTicksUntilNextStep();
		if(!$border->isScheduleRunning()){
			$sender->sendMessage($lang->tr($sender, "schedule-command.stopped", ["label" => $label, "world" => $border->getWorldName()]));
		}elseif($wait !== null){
			$sender->sendMessage($lang->tr($sender, "schedule-command.waiting", ["number" => $started + 1, "time" => Format::ticks($wait)]));
		}else{
			$sender->sendMessage($lang->tr($sender, "schedule-command.resizing"));
		}
	}

	/**
	 * @param string[] $args
	 */
	private function start(CommandSender $sender, string $label, array $args) : void{
		$border = $this->findBorder($sender, $args[0] ?? null);
		if($border === null){
			return;
		}
		$steps = count($border->getSchedule());
		if($steps === 0){
			$this->send($sender, "start.no-steps", ["world" => $border->getWorldName(), "label" => $label]);
			return;
		}
		$border->startSchedule();
		$this->save();
		$this->send($sender, "start.done", ["world" => $border->getWorldName(), "count" => $steps]);
	}

	/**
	 * @param string[] $args
	 */
	private function pregen(CommandSender $sender, string $label, array $args) : void{
		$pregenerator = $this->plugin->getPregenerator();
		if(strtolower($args[0] ?? "") === "stop"){
			$worldName = $this->worldName($sender, $args[1] ?? null);
			$job = $pregenerator->stop($worldName);
			if($job === null){
				$this->send($sender, "pregen.not-running", ["world" => $worldName]);
				return;
			}
			$this->send($sender, "pregen.stopped", ["world" => $worldName, "percent" => Pregenerator::getPercent($job)]);
			return;
		}

		$border = $this->findBorder($sender, $args[0] ?? null);
		if($border === null){
			return;
		}
		$world = $border->getWorld();
		if($world === null){
			$this->send($sender, "world-not-loaded", ["world" => $border->getWorldName()]);
			return;
		}
		$job = $pregenerator->getJob($world->getFolderName());
		if($job !== null){
			$this->send($sender, "pregen.running", ["world" => $world->getFolderName(), "percent" => Pregenerator::getPercent($job), "label" => $label]);
			return;
		}
		$total = $pregenerator->countChunks($border);
		if($total > Pregenerator::MAX_CHUNKS){
			$this->send($sender, "pregen.too-big", ["total" => Format::number($total, 0), "max" => Format::number(Pregenerator::MAX_CHUNKS, 0)]);
			return;
		}
		$pregenerator->start($border, $world, $sender);
		$this->send($sender, "pregen.started", ["world" => $world->getFolderName(), "total" => Format::number($total, 0)]);
	}

	/**
	 * @param string[] $args
	 */
	private function teleport(CommandSender $sender, array $args) : void{
		if(!$sender instanceof Player){
			$this->send($sender, "players-only");
			return;
		}
		$border = $this->findBorder($sender, $args[0] ?? null);
		if($border === null){
			return;
		}
		$world = $border->getWorld();
		if($world === null){
			$this->send($sender, "world-not-loaded", ["world" => $border->getWorldName()]);
			return;
		}
		if($sender->teleport($this->plugin->getBorderGuard()->getCenterLocation($border, $world))){
			$this->send($sender, "tp.done", ["world" => $border->getWorldName()]);
		}
	}
}
