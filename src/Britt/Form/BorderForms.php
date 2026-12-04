<?php

declare(strict_types=1);

namespace Britt\Form;

use Britt\Border\Border;
use Britt\Border\BorderShape;
use Britt\Border\ScheduleStep;
use Britt\Border\WallBlockParser;
use Britt\Command\BorderCommand;
use Britt\Lang\Lang;
use Britt\Main;
use Britt\Pregen\Pregenerator;
use Britt\Util\Format;
use Britt\Util\Parse;
use pocketmine\player\Player;
use pocketmine\utils\ConfigLoadException;
use function abs;
use function array_search;
use function count;
use function implode;
use function intdiv;
use function max;
use function str_replace;
use function ucwords;

/**
 * The /border menus.
 */
final class BorderForms{

	private const ICON_INFO = "textures/ui/magnifyingGlass";
	private const ICON_EDIT = "textures/ui/settings_glyph_color_2x";
	private const ICON_CREATE = "textures/ui/color_plus";
	private const ICON_RESIZE = "textures/ui/timer";
	private const ICON_SCHEDULE = "textures/items/clock_item";
	private const ICON_LIST = "textures/ui/World";
	private const ICON_RELOAD = "textures/ui/refresh_light";
	private const ICON_ENABLE = "textures/ui/toggle_on";
	private const ICON_DISABLE = "textures/ui/toggle_off";
	private const ICON_TELEPORT = "textures/items/ender_pearl";
	private const ICON_PREGEN = "textures/blocks/grass_side_carried";
	private const ICON_START = "textures/ui/realms_green_check";
	private const ICON_STOP = "textures/ui/realms_red_x";
	private const ICON_DELETE = "textures/ui/trash";
	private const ICON_CLOSE = "textures/ui/redX1";

	/** Shapes in the order of the edit form's dropdown. */
	private const SHAPES = [BorderShape::SQUARE, BorderShape::CIRCLE];

	public function __construct(private readonly Main $plugin){}

	private static function canView(Player $player) : bool{
		return $player->hasPermission(Main::PERMISSION_VIEW) || $player->hasPermission(Main::PERMISSION_ADMIN);
	}

	private static function canEdit(Player $player) : bool{
		return $player->hasPermission(Main::PERMISSION_ADMIN);
	}

	/**
	 * @param array<string, string|int|float> $params
	 */
	private function tr(Player $player, string $key, array $params = []) : string{
		return $this->plugin->getLang()->tr($player, $key, $params);
	}

	/**
	 * @param array<string, string|int|float> $params
	 */
	private function message(Player $player, string $key, array $params = []) : void{
		$message = $this->tr($player, $key, $params);
		if($message !== ""){
			$player->sendMessage($this->plugin->getSettings()->prefix . $message);
		}
	}

	private function title(Player $player, ?string $pageKey = null, string $page = "") : string{
		if($pageKey !== null){
			$page = $this->tr($player, $pageKey);
		}
		return $page === "" ? $this->tr($player, "form.title") : $this->tr($player, "form.title-page", ["page" => $page]);
	}

	private static function colorLabel(string $color) : string{
		return ucwords(str_replace("_", " ", $color));
	}

	/**
	 * Returns the border of the world, or tells the player it is gone.
	 */
	private function getBorder(Player $player, string $worldName) : ?Border{
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border === null){
			$this->message($player, "border-gone", ["world" => $worldName]);
		}
		return $border;
	}

	/**
	 * Returns the border if the player may edit it.
	 */
	private function getEditableBorder(Player $player, string $worldName) : ?Border{
		if(!self::canEdit($player)){
			$this->message($player, "no-permission");
			return null;
		}
		return $this->getBorder($player, $worldName);
	}

	private function save() : void{
		$this->plugin->getBorderManager()->save();
	}

	// --- Menus ---------------------------------------------------------------------------------------

	public function sendMainMenu(Player $player) : void{
		if(!self::canView($player)){
			$this->message($player, "no-permission");
			return;
		}
		$lang = $this->plugin->getLang();
		$worldName = $player->getWorld()->getFolderName();
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		$borderCount = count($this->plugin->getBorderManager()->getBorders());

		$content = $border !== null ?
			implode("\n", Format::describe($border, $lang, $player)) :
			$this->tr($player, "form.no-border-here", ["world" => $worldName]);
		$form = new SimpleForm($this->title($player), $content . "\n ");

		if($border !== null){
			$form->addButton($this->tr($player, "form.button.details"), self::ICON_INFO, fn(Player $p) => $this->sendInfo($p, $worldName));
			if(self::canEdit($player)){
				$form->addButton($this->tr($player, "form.button.edit"), self::ICON_EDIT, fn(Player $p) => $this->sendEdit($p, $worldName));
				$form->addButton($this->tr($player, "form.button.resize"), self::ICON_RESIZE, fn(Player $p) => $this->sendResize($p, $worldName));
				$form->addButton($this->scheduleButton($player, $border), self::ICON_SCHEDULE, fn(Player $p) => $this->sendSchedule($p, $worldName));
			}
		}elseif(self::canEdit($player)){
			$form->addButton($this->tr($player, "form.button.create"), self::ICON_CREATE, fn(Player $p) => $this->sendEdit($p, $worldName));
		}
		$form->addButton($this->tr($player, "form.button.all", ["count" => $borderCount]), self::ICON_LIST, fn(Player $p) => $this->sendList($p));
		if(self::canEdit($player)){
			$form->addButton($this->tr($player, "form.button.reload"), self::ICON_RELOAD, function(Player $p) : void{
				if(!self::canEdit($p)){
					$this->message($p, "no-permission");
					return;
				}
				try{
					$this->plugin->reload();
				}catch(ConfigLoadException $e){
					$this->message($p, "reload.failed", ["error" => $e->getMessage()]);
					$this->message($p, "reload.failed-hint");
					return;
				}
				$this->message($p, "reload.done");
			});
		}
		$form->addButton($this->tr($player, "form.button.close"), self::ICON_CLOSE);
		$player->sendForm($form);
	}

	private function scheduleButton(Player $player, Border $border) : string{
		return $this->tr($player, "form.button.schedule", [
			"steps" => count($border->getSchedule()),
			"state" => $border->isScheduleRunning() ? $this->tr($player, "form.button.schedule-running") : ""
		]);
	}

	public function sendList(Player $player) : void{
		if(!self::canView($player)){
			$this->message($player, "no-permission");
			return;
		}
		$lang = $this->plugin->getLang();
		$borders = $this->plugin->getBorderManager()->getBorders();
		$form = new SimpleForm(
			$this->title($player, "form.list.page"),
			count($borders) === 0 ? $this->tr($player, "list.empty") : $this->tr($player, "form.list.choose")
		);
		foreach($borders as $border){
			$worldName = $border->getWorldName(); //not the array key: PHP turns names like "123" into integer keys
			$form->addButton(
				$this->tr($player, "form.list.entry", [
					"world" => $worldName,
					"status" => $this->tr($player, $border->isEnabled() ? "status.enabled" : "status.disabled"),
					"size" => Format::size($border, $lang, $player)
				]),
				self::ICON_LIST,
				fn(Player $p) => $this->sendInfo($p, $worldName)
			);
		}
		$form->addButton($this->tr($player, "form.button.back"), null, fn(Player $p) => $this->sendMainMenu($p));
		$player->sendForm($form);
	}

	public function sendInfo(Player $player, string $worldName) : void{
		if(!self::canView($player)){
			$this->message($player, "no-permission");
			return;
		}
		$border = $this->getBorder($player, $worldName);
		if($border === null){
			return;
		}
		$form = new SimpleForm($this->title($player, page: $worldName), implode("\n", Format::describe($border, $this->plugin->getLang(), $player)) . "\n ");
		if(self::canEdit($player)){
			$form->addButton($this->tr($player, "form.button.edit"), self::ICON_EDIT, fn(Player $p) => $this->sendEdit($p, $worldName));
			$form->addButton(
				$this->tr($player, $border->isEnabled() ? "form.button.disable" : "form.button.enable"),
				$border->isEnabled() ? self::ICON_DISABLE : self::ICON_ENABLE,
				fn(Player $p) => $this->toggle($p, $worldName)
			);
			if($border->isResizing()){
				$form->addButton($this->tr($player, "form.button.stop-resize"), self::ICON_RESIZE, fn(Player $p) => $this->stopResize($p, $worldName));
			}else{
				$form->addButton($this->tr($player, "form.button.resize"), self::ICON_RESIZE, fn(Player $p) => $this->sendResize($p, $worldName));
			}
			$form->addButton($this->scheduleButton($player, $border), self::ICON_SCHEDULE, fn(Player $p) => $this->sendSchedule($p, $worldName));
			if($border->getWorld() !== null){
				$form->addButton(
					$this->tr($player, "form.button.teleport", ["x" => $border->getCenterX(), "z" => $border->getCenterZ()]),
					self::ICON_TELEPORT,
					fn(Player $p) => $this->teleportToCenter($p, $worldName)
				);
				$job = $this->plugin->getPregenerator()->getJob($worldName);
				$form->addButton(
					$job !== null ? $this->tr($player, "form.button.pregen-running", ["percent" => Pregenerator::getPercent($job)]) : $this->tr($player, "form.button.pregen"),
					self::ICON_PREGEN,
					fn(Player $p) => $this->sendPregen($p, $worldName)
				);
			}
			$form->addButton($this->tr($player, "form.button.delete"), self::ICON_DELETE, fn(Player $p) => $this->sendDelete($p, $worldName));
		}
		$form->addButton($this->tr($player, "form.button.back"), null, fn(Player $p) => $this->sendMainMenu($p));
		$player->sendForm($form);
	}

	// --- Create / edit -------------------------------------------------------------------------------

	/**
	 * Shows the form to edit a border, or to create one if the world doesn't have a border.
	 *
	 * @param string[]|bool[]|int[] $draft values to show instead of the border's current ones (after a mistake)
	 * @phpstan-param array<string, string|bool|int> $draft
	 */
	public function sendEdit(Player $player, string $worldName, array $draft = [], string $error = "") : void{
		if(!self::canEdit($player)){
			$this->message($player, "no-permission");
			return;
		}
		$settings = $this->plugin->getSettings();
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		$creating = $border === null;
		$inWorld = $player->getWorld()->getFolderName() === $worldName;

		if($border !== null){
			$current = [
				"enabled" => $border->isEnabled(),
				"radius" => (string) $border->getTargetRadius(),
				"shape" => (int) array_search($border->getShape(), self::SHAPES, true),
				"centerX" => (string) $border->getCenterX(),
				"centerZ" => (string) $border->getCenterZ(),
				"wallBlock" => $border->getWallBlockName(),
				"wallColor" => $border->getWallColor(),
			];
		}else{
			$spawn = $this->plugin->getServer()->getWorldManager()->getWorldByName($worldName)?->getSpawnLocation();
			$current = [
				"enabled" => true,
				"radius" => (string) $settings->defaultRadius,
				"shape" => (int) array_search($settings->defaultShape, self::SHAPES, true),
				"centerX" => (string) ($spawn?->getFloorX() ?? 0),
				"centerZ" => (string) ($spawn?->getFloorZ() ?? 0),
				"wallBlock" => $settings->defaultWallBlock,
				"wallColor" => $settings->defaultWallColor,
			];
		}
		$values = $draft + $current;
		$colors = WallBlockParser::getColorNames();
		$colorIndex = array_search(WallBlockParser::normalizeColor((string) $values["wallColor"]), $colors, true);

		$form = new CustomForm(
			$this->title($player, $creating ? "form.edit.page-create" : "form.edit.page-edit"),
			fn(Player $p, CustomFormResponse $response) => $this->handleEdit($p, $worldName, $current, $response)
		);
		$form->addLabel(
			($error !== "" ? $error . "\n\n" : "") .
			$this->tr($player, $creating ? "form.edit.creating" : "form.edit.editing", ["world" => $worldName]) .
			($border !== null && $border->isResizing() ? "\n" . $this->tr($player, "form.edit.resize-note") : "")
		);
		$form->addToggle("enabled", $this->tr($player, "form.edit.enabled"), (bool) $values["enabled"]);
		$form->addInput("radius", $this->tr($player, "form.edit.radius"), $this->tr($player, "form.edit.radius-hint", ["radius" => $settings->defaultRadius]), (string) $values["radius"]);
		$shapeLabels = [];
		foreach(self::SHAPES as $shape){
			$shapeLabels[] = Format::shape($shape, $this->plugin->getLang(), $player);
		}
		$form->addDropdown("shape", $this->tr($player, "form.edit.shape"), $shapeLabels, (int) $values["shape"]);
		$form->addInput("centerX", $this->tr($player, "form.edit.center-x"), "0", (string) $values["centerX"]);
		$form->addInput("centerZ", $this->tr($player, "form.edit.center-z"), "0", (string) $values["centerZ"]);
		if($inWorld){
			$position = $player->getPosition();
			$form->addToggle("useMyPosition", $this->tr($player, "form.edit.use-position", ["x" => $position->getFloorX(), "z" => $position->getFloorZ()]), (bool) ($values["useMyPosition"] ?? false));
		}
		$form->addInput("wallBlock", $this->tr($player, "form.edit.wall-block"), $this->tr($player, "form.edit.wall-block-hint"), (string) $values["wallBlock"]);
		$colorLabels = [];
		foreach($colors as $color){
			$colorLabels[] = self::colorLabel($color);
		}
		$form->addDropdown("wallColor", $this->tr($player, "form.edit.wall-color"), $colorLabels, $colorIndex === false ? 0 : $colorIndex);
		$player->sendForm($form);
	}

	/**
	 * @phpstan-param array{enabled: bool, radius: string, shape: int, centerX: string, centerZ: string, wallBlock: string, wallColor: string} $shown
	 */
	private function handleEdit(Player $player, string $worldName, array $shown, CustomFormResponse $response) : void{
		if(!self::canEdit($player)){
			$this->message($player, "no-permission");
			return;
		}
		$colors = WallBlockParser::getColorNames();
		$draft = [
			"enabled" => $response->getBool("enabled"),
			"radius" => $response->getString("radius"),
			"shape" => $response->getInt("shape"),
			"centerX" => $response->getString("centerX"),
			"centerZ" => $response->getString("centerZ"),
			"useMyPosition" => $response->has("useMyPosition") && $response->getBool("useMyPosition"),
			"wallBlock" => $response->getString("wallBlock"),
			"wallColor" => $colors[$response->getInt("wallColor")] ?? WallBlockParser::NO_COLOR,
		];

		$radius = Parse::int($draft["radius"]);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->sendEdit($player, $worldName, $draft, $this->tr($player, "radius-invalid", ["min" => Border::MIN_RADIUS, "max" => Format::number(Border::MAX_RADIUS, 0)]));
			return;
		}
		$shape = self::SHAPES[$draft["shape"]] ?? BorderShape::SQUARE;
		if($draft["useMyPosition"] && $player->getWorld()->getFolderName() === $worldName){
			$centerX = $player->getPosition()->getFloorX();
			$centerZ = $player->getPosition()->getFloorZ();
		}else{
			$centerX = Parse::int($draft["centerX"]);
			$centerZ = Parse::int($draft["centerZ"]);
			if($centerX === null || $centerZ === null || abs($centerX) > Border::MAX_COORDINATE || abs($centerZ) > Border::MAX_COORDINATE){
				$this->sendEdit($player, $worldName, $draft, $this->tr($player, "center-invalid"));
				return;
			}
		}
		try{
			WallBlockParser::parse($draft["wallBlock"], $draft["wallColor"]);
		}catch(\InvalidArgumentException $e){
			$this->sendEdit($player, $worldName, $draft, $this->tr($player, "block-invalid", ["error" => $e->getMessage()]));
			return;
		}

		$manager = $this->plugin->getBorderManager();
		$border = $manager->getBorder($worldName);
		$created = $border === null;
		if($border === null){
			$border = new Border($worldName, $centerX, $centerZ, $radius, $draft["enabled"], $draft["wallBlock"], $draft["wallColor"]);
			$border->setShape($shape);
			$manager->addBorder($border);
		}else{
			//applied as one change, so players aren't pushed around by a half-applied edit
			$border->update(function(Border $border) use ($draft, $shown, $radius, $shape, $centerX, $centerZ) : void{
				//only apply the radius if it was changed, so an untouched field doesn't stop a timed resize
				if($draft["radius"] !== $shown["radius"]){
					$border->setRadius($radius);
				}
				$border->setShape($shape);
				$border->setCenter($centerX, $centerZ);
				$border->setEnabled($draft["enabled"]);
				$border->setWallBlock($draft["wallBlock"], $draft["wallColor"]);
			});
		}
		$this->save();

		$this->message($player, $created ? "form.edit.created" : "form.edit.saved", [
			"world" => $worldName,
			"size" => Format::size($border, $this->plugin->getLang(), $player),
			"x" => $border->getCenterX(),
			"z" => $border->getCenterZ()
		]);
		$this->sendInfo($player, $worldName);
	}

	// --- Timed resize --------------------------------------------------------------------------------

	/**
	 * @phpstan-param array<string, string> $draft
	 */
	public function sendResize(Player $player, string $worldName, array $draft = [], string $error = "") : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$form = new CustomForm(
			$this->title($player, "form.resize.page"),
			function(Player $p, CustomFormResponse $response) use ($worldName) : void{
				$this->handleResize($p, $worldName, ["radius" => $response->getString("radius"), "time" => $response->getString("time")]);
			}
		);
		$form->addLabel(
			($error !== "" ? $error . "\n\n" : "") .
			$this->tr($player, "form.resize.text", Format::placeholders($border, $this->plugin->getLang(), $player))
		);
		$form->addInput("radius", $this->tr($player, "form.resize.radius"), $this->tr($player, "form.resize.radius-hint", ["radius" => max(Border::MIN_RADIUS, $border->getRadius() >> 1)]), $draft["radius"] ?? "");
		$form->addInput("time", $this->tr($player, "form.resize.time"), $this->tr($player, "form.resize.time-hint"), $draft["time"] ?? "5m");
		$player->sendForm($form);
	}

	/**
	 * @phpstan-param array{radius: string, time: string} $draft
	 */
	private function handleResize(Player $player, string $worldName, array $draft) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$radius = Parse::int($draft["radius"]);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->sendResize($player, $worldName, $draft, $this->tr($player, "radius-invalid", ["min" => Border::MIN_RADIUS, "max" => Format::number(Border::MAX_RADIUS, 0)]));
			return;
		}
		$seconds = Parse::duration($draft["time"]);
		if($seconds === null || $seconds > BorderCommand::MAX_SECONDS){
			$this->sendResize($player, $worldName, $draft, $this->tr($player, "time-invalid"));
			return;
		}
		$border->resizeTo($radius, $seconds * 20);
		$this->save();
		$params = Format::placeholders($border, $this->plugin->getLang(), $player);
		$params["time"] = Format::duration($seconds);
		$this->message($player, $seconds > 0 ? "resize-command.done" : "radius.done", $params);
	}

	private function stopResize(Player $player, string $worldName) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$border->cancelResize();
		$this->save();
		$this->message($player, "stop.done", Format::placeholders($border, $this->plugin->getLang(), $player));
		$this->sendInfo($player, $worldName);
	}

	// --- Shrink schedule -----------------------------------------------------------------------------

	public function sendSchedule(Player $player, string $worldName) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$lang = $this->plugin->getLang();
		$steps = $border->getSchedule();
		$started = $border->getScheduleStepsStarted();
		$lines = [$this->tr($player, "form.schedule.text"), ""];
		if(count($steps) === 0){
			$lines[] = $this->tr($player, "form.schedule.empty");
		}
		foreach($steps as $index => $step){
			$lines[] = $this->tr($player, $index < $started ? "schedule-command.step-done" : "schedule-command.step", self::stepParams($step, $index, $border, $lang, $player));
		}
		$status = Format::scheduleStatus($border, $lang, $player);
		if($status !== null){
			$lines[] = "";
			$lines[] = $status;
		}

		$form = new SimpleForm($this->title($player, "form.schedule.page"), implode("\n", $lines) . "\n ");
		if($border->isScheduleRunning()){
			$form->addButton($this->tr($player, "form.button.stop-schedule"), self::ICON_STOP, function(Player $p) use ($worldName) : void{
				$border = $this->getEditableBorder($p, $worldName);
				if($border !== null){
					$border->update(function(Border $border) : void{
						$border->stopSchedule();
						$border->cancelResize();
					});
					$this->save();
					$this->message($p, "stop.done", Format::placeholders($border, $this->plugin->getLang(), $p));
					$this->sendSchedule($p, $worldName);
				}
			});
		}elseif(count($steps) > 0){
			$form->addButton($this->tr($player, "form.button.start"), self::ICON_START, function(Player $p) use ($worldName) : void{
				$border = $this->getEditableBorder($p, $worldName);
				if($border !== null && count($border->getSchedule()) > 0){
					$border->startSchedule();
					$this->save();
					$this->message($p, "start.done", ["world" => $worldName, "count" => count($border->getSchedule())]);
				}
			});
		}
		$form->addButton($this->tr($player, "form.button.add-step"), self::ICON_CREATE, fn(Player $p) => $this->sendAddStep($p, $worldName));
		if(count($steps) > 0){
			$form->addButton($this->tr($player, "form.button.remove-step"), self::ICON_EDIT, fn(Player $p) => $this->sendRemoveStep($p, $worldName));
			$form->addButton($this->tr($player, "form.button.clear"), self::ICON_DELETE, fn(Player $p) => $this->sendClearSchedule($p, $worldName));
		}
		$form->addButton($this->tr($player, "form.button.back"), null, fn(Player $p) => $this->sendInfo($p, $worldName));
		$player->sendForm($form);
	}

	/**
	 * @return array<string, string|int>
	 */
	private static function stepParams(ScheduleStep $step, int $index, Border $border, Lang $lang, Player $player) : array{
		return [
			"number" => $index + 1,
			"wait" => Format::duration(intdiv($step->waitTicks, 20)),
			"size" => Format::sizeOf($border->getShape(), $step->radius, $lang, $player),
			"time" => Format::duration(intdiv($step->durationTicks, 20))
		];
	}

	/**
	 * @phpstan-param array<string, string> $draft
	 */
	private function sendAddStep(Player $player, string $worldName, array $draft = [], string $error = "") : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$steps = $border->getSchedule();
		//suggest halving the size of the last step
		$lastRadius = count($steps) > 0 ? $steps[count($steps) - 1]->radius : $border->getRadius();
		$form = new CustomForm(
			$this->title($player, "form.schedule.add-page"),
			function(Player $p, CustomFormResponse $response) use ($worldName) : void{
				$this->handleAddStep($p, $worldName, [
					"wait" => $response->getString("wait"),
					"radius" => $response->getString("radius"),
					"time" => $response->getString("time")
				]);
			}
		);
		$form->addLabel(($error !== "" ? $error . "\n\n" : "") . $this->tr($player, "form.schedule.text"));
		$form->addInput("wait", $this->tr($player, "form.schedule.wait"), $this->tr($player, "form.schedule.wait-hint"), $draft["wait"] ?? "10m");
		$form->addInput("radius", $this->tr($player, "form.schedule.radius"), $this->tr($player, "form.resize.radius-hint", ["radius" => max(Border::MIN_RADIUS, $lastRadius >> 1)]), $draft["radius"] ?? (string) max(Border::MIN_RADIUS, $lastRadius >> 1));
		$form->addInput("time", $this->tr($player, "form.schedule.time"), $this->tr($player, "form.resize.time-hint"), $draft["time"] ?? "5m");
		$player->sendForm($form);
	}

	/**
	 * @phpstan-param array{wait: string, radius: string, time: string} $draft
	 */
	private function handleAddStep(Player $player, string $worldName, array $draft) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$wait = Parse::duration($draft["wait"]);
		$time = Parse::duration($draft["time"]);
		if($wait === null || $time === null || $wait > BorderCommand::MAX_SECONDS || $time > BorderCommand::MAX_SECONDS){
			$this->sendAddStep($player, $worldName, $draft, $this->tr($player, "time-invalid"));
			return;
		}
		$radius = Parse::int($draft["radius"]);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->sendAddStep($player, $worldName, $draft, $this->tr($player, "radius-invalid", ["min" => Border::MIN_RADIUS, "max" => Format::number(Border::MAX_RADIUS, 0)]));
			return;
		}
		$step = new ScheduleStep($wait * 20, $radius, $time * 20);
		$border->addScheduleStep($step);
		$this->save();
		$this->message($player, "schedule-command.added", ["world" => $worldName] + self::stepParams($step, count($border->getSchedule()) - 1, $border, $this->plugin->getLang(), $player));
		$this->sendSchedule($player, $worldName);
	}

	private function sendRemoveStep(Player $player, string $worldName) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$options = [];
		foreach($border->getSchedule() as $index => $step){
			$options[] = $this->tr($player, "schedule-command.step", self::stepParams($step, $index, $border, $this->plugin->getLang(), $player));
		}
		if(count($options) === 0){
			$this->sendSchedule($player, $worldName);
			return;
		}
		$form = new CustomForm(
			$this->title($player, "form.schedule.remove-page"),
			function(Player $p, CustomFormResponse $response) use ($worldName) : void{
				$border = $this->getEditableBorder($p, $worldName);
				if($border === null){
					return;
				}
				$number = $response->getInt("step") + 1;
				if($border->removeScheduleStep($number - 1)){
					$this->save();
					$this->message($p, "schedule-command.removed", ["number" => $number, "world" => $worldName]);
				}
				$this->sendSchedule($p, $worldName);
			}
		);
		$form->addDropdown("step", $this->tr($player, "form.schedule.remove-choose"), $options);
		$player->sendForm($form);
	}

	private function sendClearSchedule(Player $player, string $worldName) : void{
		if(!self::canEdit($player)){
			$this->message($player, "no-permission");
			return;
		}
		$player->sendForm(new ModalForm(
			$this->title($player, "form.schedule.page"),
			$this->tr($player, "form.schedule.clear-text", ["world" => $worldName]),
			$this->tr($player, "form.delete.confirm"),
			$this->tr($player, "form.cancel"),
			function(Player $p, bool $confirmed) use ($worldName) : void{
				if($confirmed){
					$border = $this->getEditableBorder($p, $worldName);
					if($border === null){
						return;
					}
					$border->update(function(Border $border) : void{
						$border->stopSchedule();
						$border->setSchedule([]);
					});
					$this->save();
					$this->message($p, "schedule-command.cleared", ["world" => $worldName]);
				}
				$this->sendSchedule($p, $worldName);
			}
		));
	}

	// --- Other actions -------------------------------------------------------------------------------

	private function toggle(Player $player, string $worldName) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$border->setEnabled(!$border->isEnabled());
		$this->save();
		$this->message($player, $border->isEnabled() ? "toggle.enabled" : "toggle.disabled", ["world" => $worldName]);
		$this->sendInfo($player, $worldName);
	}

	private function teleportToCenter(Player $player, string $worldName) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$world = $border->getWorld();
		if($world === null){
			$this->message($player, "world-not-loaded", ["world" => $worldName]);
			return;
		}
		if($player->teleport($this->plugin->getBorderGuard()->getCenterLocation($border, $world))){
			$this->message($player, "tp.done", ["world" => $worldName]);
		}
	}

	private function sendPregen(Player $player, string $worldName) : void{
		$border = $this->getEditableBorder($player, $worldName);
		if($border === null){
			return;
		}
		$pregenerator = $this->plugin->getPregenerator();
		$job = $pregenerator->stop($worldName);
		if($job !== null){
			$this->message($player, "pregen.stopped", ["world" => $worldName, "percent" => Pregenerator::getPercent($job)]);
			$this->sendInfo($player, $worldName);
			return;
		}
		$total = $pregenerator->countChunks($border);
		if($total > Pregenerator::MAX_CHUNKS){
			$this->message($player, "pregen.too-big", ["total" => Format::number($total, 0), "max" => Format::number(Pregenerator::MAX_CHUNKS, 0)]);
			return;
		}
		$player->sendForm(new ModalForm(
			$this->title($player, "form.pregen.page"),
			$this->tr($player, "form.pregen.text", ["world" => $worldName, "total" => Format::number($total, 0)]),
			$this->tr($player, "form.pregen.confirm"),
			$this->tr($player, "form.cancel"),
			function(Player $p, bool $confirmed) use ($worldName) : void{
				if(!$confirmed){
					$this->sendInfo($p, $worldName);
					return;
				}
				$border = $this->getEditableBorder($p, $worldName);
				$world = $border?->getWorld();
				if($border === null || $world === null){
					$this->message($p, "world-not-loaded", ["world" => $worldName]);
					return;
				}
				$pregenerator = $this->plugin->getPregenerator();
				if($pregenerator->getJob($worldName) !== null){
					return;
				}
				try{
					$job = $pregenerator->start($border, $world, $p);
				}catch(\InvalidArgumentException){
					return; //the border grew since the form was shown
				}
				$this->message($p, "pregen.started", ["world" => $worldName, "total" => Format::number($job->total, 0)]);
			}
		));
	}

	private function sendDelete(Player $player, string $worldName) : void{
		if(!self::canEdit($player)){
			$this->message($player, "no-permission");
			return;
		}
		$player->sendForm(new ModalForm(
			$this->title($player, "form.delete.page"),
			$this->tr($player, "form.delete.text", ["world" => $worldName]),
			$this->tr($player, "form.delete.confirm"),
			$this->tr($player, "form.cancel"),
			function(Player $p, bool $confirmed) use ($worldName) : void{
				if(!$confirmed){
					$this->sendInfo($p, $worldName);
					return;
				}
				if(!self::canEdit($p)){
					$this->message($p, "no-permission");
					return;
				}
				$manager = $this->plugin->getBorderManager();
				if($manager->removeBorder($worldName)){
					$this->save();
					$this->message($p, "delete.done", ["world" => $worldName]);
				}
				$this->sendList($p);
			}
		));
	}
}
