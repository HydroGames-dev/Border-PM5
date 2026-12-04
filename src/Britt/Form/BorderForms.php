<?php

declare(strict_types=1);

namespace Britt\Form;

use Britt\Border\Border;
use Britt\Border\WallBlockParser;
use Britt\Main;
use Britt\Util\Format;
use Britt\Util\Parse;
use pocketmine\player\Player;
use pocketmine\utils\ConfigLoadException;
use pocketmine\utils\TextFormat as TF;
use function abs;
use function array_search;
use function count;
use function implode;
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
	private const ICON_LIST = "textures/ui/World";
	private const ICON_RELOAD = "textures/ui/refresh_light";
	private const ICON_ENABLE = "textures/ui/toggle_on";
	private const ICON_DISABLE = "textures/ui/toggle_off";
	private const ICON_TELEPORT = "textures/items/ender_pearl";
	private const ICON_DELETE = "textures/ui/trash";
	private const ICON_CLOSE = "textures/ui/redX1";

	private const TITLE = TF::BOLD . TF::DARK_RED . "World " . TF::WHITE . "Border";

	public function __construct(private readonly Main $plugin){}

	private static function canView(Player $player) : bool{
		return $player->hasPermission(Main::PERMISSION_VIEW) || $player->hasPermission(Main::PERMISSION_ADMIN);
	}

	private static function canEdit(Player $player) : bool{
		return $player->hasPermission(Main::PERMISSION_ADMIN);
	}

	private function message(Player $player, string $message) : void{
		$player->sendMessage($this->plugin->getSettings()->prefix . $message);
	}

	private function noPermission(Player $player) : void{
		$this->message($player, TF::RED . "You don't have permission to do that.");
	}

	private static function button(string $title, string $subtitle) : string{
		return TF::BOLD . TF::DARK_GRAY . $title . TF::RESET . "\n" . TF::GRAY . $subtitle;
	}

	private static function colorLabel(string $color) : string{
		return ucwords(str_replace("_", " ", $color));
	}

	public function sendMainMenu(Player $player) : void{
		if(!self::canView($player)){
			$this->noPermission($player);
			return;
		}
		$worldName = $player->getWorld()->getFolderName();
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		$borderCount = count($this->plugin->getBorderManager()->getBorders());

		$content = $border !== null ?
			implode("\n", Format::describe($border, $player->getPosition())) :
			TF::GRAY . "There is no border in " . TF::WHITE . $worldName . TF::GRAY . ".";
		$form = new SimpleForm(self::TITLE, $content . "\n ");

		if($border !== null){
			$form->addButton(self::button("Border Details", "Size, centre and wall"), self::ICON_INFO, fn(Player $p) => $this->sendInfo($p, $worldName));
			if(self::canEdit($player)){
				$form->addButton(self::button("Edit Border", "Change size, centre or wall"), self::ICON_EDIT, fn(Player $p) => $this->sendEdit($p, $worldName));
				$form->addButton(self::button("Timed Resize", "Shrink or grow over time"), self::ICON_RESIZE, fn(Player $p) => $this->sendResize($p, $worldName));
			}
		}elseif(self::canEdit($player)){
			$form->addButton(self::button("Create Border", "Add a border to this world"), self::ICON_CREATE, fn(Player $p) => $this->sendEdit($p, $worldName));
		}
		$form->addButton(self::button("All Borders", $borderCount . " world" . ($borderCount === 1 ? "" : "s") . " with a border"), self::ICON_LIST, fn(Player $p) => $this->sendList($p));
		if(self::canEdit($player)){
			$form->addButton(self::button("Reload", "Reload config.yml and borders.yml"), self::ICON_RELOAD, function(Player $p) : void{
				if(!self::canEdit($p)){
					$this->noPermission($p);
					return;
				}
				try{
					$this->plugin->reload();
				}catch(ConfigLoadException $e){
					$this->message($p, TF::RED . "Could not reload: " . TF::WHITE . $e->getMessage() . "\n" . TF::RED . "Fix the file and try again. The current settings and borders are still in use.");
					return;
				}
				$this->message($p, TF::GREEN . "Reloaded config.yml and borders.yml.");
			});
		}
		$form->addButton(self::button("Close", "Exit the menu"), self::ICON_CLOSE);
		$player->sendForm($form);
	}

	public function sendList(Player $player) : void{
		if(!self::canView($player)){
			$this->noPermission($player);
			return;
		}
		$borders = $this->plugin->getBorderManager()->getBorders();
		$form = new SimpleForm(
			self::TITLE . TF::RESET . TF::DARK_GRAY . " - All",
			count($borders) === 0 ? TF::GRAY . "No world has a border yet." : TF::GRAY . "Choose a border to see its details."
		);
		foreach($borders as $border){
			$worldName = $border->getWorldName(); //not the array key: PHP turns names like "123" into integer keys
			$status = $border->isEnabled() ? TF::DARK_GREEN . "Enabled" : TF::DARK_RED . "Disabled";
			$form->addButton(
				TF::BOLD . TF::DARK_GRAY . $worldName . TF::RESET . "\n" . $status . TF::DARK_GRAY . " | " . TF::GRAY . Format::size($border),
				self::ICON_LIST,
				fn(Player $p) => $this->sendInfo($p, $worldName)
			);
		}
		$form->addButton(self::button("Back", "Return to the main menu"), null, fn(Player $p) => $this->sendMainMenu($p));
		$player->sendForm($form);
	}

	public function sendInfo(Player $player, string $worldName) : void{
		if(!self::canView($player)){
			$this->noPermission($player);
			return;
		}
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border === null){
			$this->message($player, TF::RED . "The border of " . TF::WHITE . $worldName . TF::RED . " no longer exists.");
			return;
		}
		$form = new SimpleForm(self::TITLE . TF::RESET . TF::DARK_GRAY . " - " . $worldName, implode("\n", Format::describe($border, $player->getPosition())) . "\n ");
		if(self::canEdit($player)){
			$form->addButton(self::button("Edit Border", "Change size, centre or wall"), self::ICON_EDIT, fn(Player $p) => $this->sendEdit($p, $worldName));
			$form->addButton(
				self::button($border->isEnabled() ? "Disable" : "Enable", $border->isEnabled() ? "Let players leave freely" : "Start enforcing this border"),
				$border->isEnabled() ? self::ICON_DISABLE : self::ICON_ENABLE,
				fn(Player $p) => $this->toggle($p, $worldName)
			);
			if($border->isResizing()){
				$form->addButton(self::button("Stop Resizing", "Keep the current size"), self::ICON_RESIZE, fn(Player $p) => $this->stopResize($p, $worldName));
			}else{
				$form->addButton(self::button("Timed Resize", "Shrink or grow over time"), self::ICON_RESIZE, fn(Player $p) => $this->sendResize($p, $worldName));
			}
			if($border->getWorld() !== null){
				$form->addButton(self::button("Teleport to Centre", "X " . $border->getCenterX() . ", Z " . $border->getCenterZ()), self::ICON_TELEPORT, fn(Player $p) => $this->teleportToCenter($p, $worldName));
			}
			$form->addButton(self::button("Delete Border", "Remove this border"), self::ICON_DELETE, fn(Player $p) => $this->sendDelete($p, $worldName));
		}
		$form->addButton(self::button("Back", "Return to the main menu"), null, fn(Player $p) => $this->sendMainMenu($p));
		$player->sendForm($form);
	}

	/**
	 * Shows the form to edit a border, or to create one if the world doesn't have a border.
	 *
	 * @param string[]|bool[] $draft values to show instead of the border's current ones (after a mistake)
	 * @phpstan-param array<string, string|bool|int> $draft
	 */
	public function sendEdit(Player $player, string $worldName, array $draft = [], string $error = "") : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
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
			self::TITLE . TF::RESET . TF::DARK_GRAY . " - " . ($creating ? "Create" : "Edit"),
			fn(Player $p, CustomFormResponse $response) => $this->handleEdit($p, $worldName, $current, $response)
		);
		$form->addLabel(
			($error !== "" ? TF::RED . $error . "\n\n" : "") .
			TF::GRAY . ($creating ? "Creating a border for " : "Editing the border of ") . TF::WHITE . $worldName . TF::GRAY . "." .
			($border !== null && $border->isResizing() ? "\n" . TF::YELLOW . "Changing the radius stops the running timed resize." : "")
		);
		$form->addToggle("enabled", "Enabled", (bool) $values["enabled"]);
		$form->addInput("radius", "Radius " . TF::GRAY . "(blocks from the centre to each edge)", "e.g. " . $settings->defaultRadius, (string) $values["radius"]);
		$form->addInput("centerX", "Centre X", "e.g. 0", (string) $values["centerX"]);
		$form->addInput("centerZ", "Centre Z", "e.g. 0", (string) $values["centerZ"]);
		if($inWorld){
			$form->addToggle("useMyPosition", "Use my position as the centre " . TF::GRAY . "(X " . $player->getPosition()->getFloorX() . ", Z " . $player->getPosition()->getFloorZ() . ")", (bool) ($values["useMyPosition"] ?? false));
		}
		$form->addInput("wallBlock", "Wall block", "e.g. stained_glass, glass, barrier", (string) $values["wallBlock"]);
		$colorLabels = [];
		foreach($colors as $color){
			$colorLabels[] = self::colorLabel($color);
		}
		$form->addDropdown("wallColor", "Wall colour " . TF::GRAY . "(for colourable blocks)", $colorLabels, $colorIndex === false ? 0 : $colorIndex);
		$player->sendForm($form);
	}

	/**
	 * @phpstan-param array{enabled: bool, radius: string, centerX: string, centerZ: string, wallBlock: string, wallColor: string} $shown
	 */
	private function handleEdit(Player $player, string $worldName, array $shown, CustomFormResponse $response) : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$colors = WallBlockParser::getColorNames();
		$draft = [
			"enabled" => $response->getBool("enabled"),
			"radius" => $response->getString("radius"),
			"centerX" => $response->getString("centerX"),
			"centerZ" => $response->getString("centerZ"),
			"useMyPosition" => $response->has("useMyPosition") && $response->getBool("useMyPosition"),
			"wallBlock" => $response->getString("wallBlock"),
			"wallColor" => $colors[$response->getInt("wallColor")] ?? WallBlockParser::NO_COLOR,
		];

		$radius = Parse::int($draft["radius"]);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->sendEdit($player, $worldName, $draft, "The radius must be a whole number from " . Border::MIN_RADIUS . " to " . Format::number(Border::MAX_RADIUS, 0) . ".");
			return;
		}
		if($draft["useMyPosition"] && $player->getWorld()->getFolderName() === $worldName){
			$centerX = $player->getPosition()->getFloorX();
			$centerZ = $player->getPosition()->getFloorZ();
		}else{
			$centerX = Parse::int($draft["centerX"]);
			$centerZ = Parse::int($draft["centerZ"]);
			if($centerX === null || $centerZ === null || abs($centerX) > Border::MAX_COORDINATE || abs($centerZ) > Border::MAX_COORDINATE){
				$this->sendEdit($player, $worldName, $draft, "The centre X and Z must be whole numbers.");
				return;
			}
		}
		try{
			WallBlockParser::parse($draft["wallBlock"], $draft["wallColor"]);
		}catch(\InvalidArgumentException $e){
			$this->sendEdit($player, $worldName, $draft, $e->getMessage() . ". Try stained_glass, glass or barrier.");
			return;
		}

		$manager = $this->plugin->getBorderManager();
		$border = $manager->getBorder($worldName);
		$created = $border === null;
		if($border === null){
			$border = new Border($worldName, $centerX, $centerZ, $radius, $draft["enabled"], $draft["wallBlock"], $draft["wallColor"]);
			$manager->addBorder($border);
		}else{
			//applied as one change, so players aren't pushed around by a half-applied edit
			$border->update(function(Border $border) use ($draft, $shown, $radius, $centerX, $centerZ) : void{
				//only apply the radius if it was changed, so an untouched field doesn't stop a timed resize
				if($draft["radius"] !== $shown["radius"]){
					$border->setRadius($radius);
				}
				$border->setCenter($centerX, $centerZ);
				$border->setEnabled($draft["enabled"]);
				$border->setWallBlock($draft["wallBlock"], $draft["wallColor"]);
			});
		}
		$manager->save();

		$this->message($player, TF::GREEN . ($created ? "Created" : "Saved") . " the border of " . TF::WHITE . $worldName . TF::GREEN . ": " . TF::WHITE . Format::size($border) . TF::GREEN . " centred on X " . $border->getCenterX() . ", Z " . $border->getCenterZ() . ".");
		$this->sendInfo($player, $worldName);
	}

	/**
	 * @phpstan-param array<string, string> $draft
	 */
	public function sendResize(Player $player, string $worldName, array $draft = [], string $error = "") : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border === null){
			$this->message($player, TF::RED . "The border of " . TF::WHITE . $worldName . TF::RED . " no longer exists.");
			return;
		}
		$form = new CustomForm(
			self::TITLE . TF::RESET . TF::DARK_GRAY . " - Timed Resize",
			function(Player $p, CustomFormResponse $response) use ($worldName) : void{
				$this->handleResize($p, $worldName, ["radius" => $response->getString("radius"), "time" => $response->getString("time")]);
			}
		);
		$form->addLabel(
			($error !== "" ? TF::RED . $error . "\n\n" : "") .
			TF::GRAY . "Smoothly shrink or grow the border of " . TF::WHITE . $worldName . TF::GRAY . ".\n" .
			TF::GRAY . "Current size: " . TF::WHITE . Format::size($border) . TF::GRAY . " (radius " . $border->getRadius() . ")"
		);
		$form->addInput("radius", "New radius", "e.g. " . max(Border::MIN_RADIUS, $border->getRadius() >> 1), $draft["radius"] ?? "");
		$form->addInput("time", "Duration " . TF::GRAY . "(e.g. 90s, 5m, 1h30m)", "e.g. 5m", $draft["time"] ?? "5m");
		$player->sendForm($form);
	}

	/**
	 * @phpstan-param array{radius: string, time: string} $draft
	 */
	private function handleResize(Player $player, string $worldName, array $draft) : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border === null){
			$this->message($player, TF::RED . "The border of " . TF::WHITE . $worldName . TF::RED . " no longer exists.");
			return;
		}
		$radius = Parse::int($draft["radius"]);
		if($radius === null || $radius < Border::MIN_RADIUS || $radius > Border::MAX_RADIUS){
			$this->sendResize($player, $worldName, $draft, "The radius must be a whole number from " . Border::MIN_RADIUS . " to " . Format::number(Border::MAX_RADIUS, 0) . ".");
			return;
		}
		$seconds = Parse::duration($draft["time"]);
		if($seconds === null || $seconds > 86400){
			$this->sendResize($player, $worldName, $draft, "The duration must be up to 24 hours, like 90s, 5m or 1h30m.");
			return;
		}
		$border->resizeTo($radius, $seconds * 20);
		$this->plugin->getBorderManager()->save();
		$this->message($player, TF::GREEN . "The border of " . TF::WHITE . $worldName . TF::GREEN . " is " . ($seconds > 0 ? "resizing to " : "now ") . TF::WHITE . Format::targetSize($border) . TF::GREEN . ($seconds > 0 ? " over " . Format::duration($seconds) : "") . ".");
	}

	private function stopResize(Player $player, string $worldName) : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border !== null){
			$border->cancelResize();
			$this->plugin->getBorderManager()->save();
			$this->message($player, TF::GREEN . "Stopped resizing. The border stays " . TF::WHITE . Format::size($border) . TF::GREEN . ".");
		}
		$this->sendInfo($player, $worldName);
	}

	private function toggle(Player $player, string $worldName) : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		if($border !== null){
			$border->setEnabled(!$border->isEnabled());
			$this->plugin->getBorderManager()->save();
			$this->message($player, TF::GREEN . "The border of " . TF::WHITE . $worldName . TF::GREEN . " is now " . ($border->isEnabled() ? "enabled" : TF::RED . "disabled") . TF::GREEN . ".");
		}
		$this->sendInfo($player, $worldName);
	}

	private function teleportToCenter(Player $player, string $worldName) : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$border = $this->plugin->getBorderManager()->getBorder($worldName);
		$world = $border?->getWorld();
		if($border === null || $world === null){
			$this->message($player, TF::RED . "The world " . TF::WHITE . $worldName . TF::RED . " isn't loaded.");
			return;
		}
		$player->teleport($this->plugin->getBorderGuard()->getCenterLocation($border, $world));
		$this->message($player, TF::GREEN . "Teleported to the centre of the border.");
	}

	private function sendDelete(Player $player, string $worldName) : void{
		if(!self::canEdit($player)){
			$this->noPermission($player);
			return;
		}
		$player->sendForm(new ModalForm(
			self::TITLE . TF::RESET . TF::DARK_GRAY . " - Delete",
			TF::GRAY . "Delete the border of " . TF::WHITE . $worldName . TF::GRAY . "?\n\nPlayers will be able to go anywhere in this world. This can't be undone.",
			TF::DARK_RED . "Delete",
			"Cancel",
			function(Player $p, bool $confirmed) use ($worldName) : void{
				if(!$confirmed){
					$this->sendInfo($p, $worldName);
					return;
				}
				if(!self::canEdit($p)){
					$this->noPermission($p);
					return;
				}
				$manager = $this->plugin->getBorderManager();
				if($manager->removeBorder($worldName)){
					$manager->save();
					$this->message($p, TF::GREEN . "Deleted the border of " . TF::WHITE . $worldName . TF::GREEN . ".");
				}
				$this->sendList($p);
			}
		));
	}
}
