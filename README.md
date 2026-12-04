# World Border | PM5
<p align="center">
	<a href="https://github.com/HydroGames-dev/Border-PM5">
	<img src="assets/icon.png?raw=true"/></a><br>
	A fast, customisable world border for <a href="https://github.com/axolotl-pm/PocketMine-MP">Axolotl-PM</a> and PocketMine-MP 5.
</p>

## 🗳 Features
- **One border per world**, each with its own size, centre and wall block.
- **Client-side wall** that appears as players get close: only nearby players see it and the real world is never changed.
- **Smooth push-back**: players bounce back from the edge (or are teleported back, if you prefer), with a title, sound and cooldown.
- **Timed resizes** for UHC-style games: shrink or grow a border over time, with chat announcements.
- **In-game menus** (`/border`) to create, edit, resize, enable/disable, teleport to and delete borders, plus full console commands.
- **Bundled sound pack** that is added to the server automatically.
- **API and events** for other plugins (scoreboards, boss bars, minigames...).
- Upgrades settings from older versions automatically.

## 📋 Requirements
- [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) 5.51 or newer (Minecraft: Bedrock Edition 1.26.60)
- or PocketMine-MP 5.33 or newer

## 🔌 Installation
1. Put `Border-PM5.phar` in your server's `plugins` folder.
2. Start the server. A border is created around the spawn of your default world.
3. Join and run `/border` to change it.

The **BorderSound** resource pack (custom border sound) is added to the server automatically.
If you'd rather install it yourself, copy `resources/BorderSound.zip` into `resource_packs/`, add it to
`resource_packs.yml` and set `resource-pack.auto-register: false` in the config.

## ⌨️ Commands
`/border` can also be used as `/bd` or `/worldborder`. `[world]` defaults to the world you are in
(the default world from the console).

| Command | Description | Permission |
|:--|:--|:--|
| `/border` | Open the border menu | `border.view` |
| `/border info [world]` | Show a border's details | `border.view` |
| `/border list` | List every border | `border.view` |
| `/border create [world] [radius]` | Add a border, centred on the world spawn | `border.admin` |
| `/border edit [world]` | Edit a border in a menu | `border.admin` |
| `/border radius <radius> [world]` | Change the size right away | `border.admin` |
| `/border resize <radius> <time> [world]` | Shrink or grow over time, e.g. `/border resize 25 5m` | `border.admin` |
| `/border stop [world]` | Stop a timed resize | `border.admin` |
| `/border center [<x> <z>] [world]` | Move the centre (no coordinates: your position) | `border.admin` |
| `/border wall <block> [colour] [world]` | Change the wall, e.g. `/border wall stained_glass blue` | `border.admin` |
| `/border toggle [world]` | Enable or disable a border (also `enable` / `disable`) | `border.admin` |
| `/border tp [world]` | Teleport to a border's centre | `border.admin` |
| `/border delete <world>` | Remove a border | `border.admin` |
| `/border reload` | Reload `config.yml` and `borders.yml` | `border.admin` |

## 🔐 Permissions
| Permission | Default | Description |
|:--|:--|:--|
| `border.view` | op | View borders with `/border` |
| `border.admin` | op | Create, change and delete borders |
| `border.bypass` | nobody | Cross borders freely (the wall is not shown either) |

## ⚙️ Configuration
**Sizes:** the *radius* is the number of blocks from the centre to each edge, so a radius of `50` makes a
`101 x 101` block play area.

- `borders.yml` stores the borders. It's easiest to manage them in-game, but you can edit the file and run `/border reload`
  (straight away: changes made in-game are saved over the file):
  ```yaml
  world:
    enabled: true
    center-x: 0
    center-z: 0
    radius: 50
    wall-block: stained_glass
    wall-color: red
  ```
  A border that is being resized also has `resize-to` (the target radius) and `resize-ticks` (time left, 20 per second),
  so the resize carries on after a restart.
- `config.yml` holds the settings, each explained in the file:
  - `defaults` - radius and wall used for new borders.
  - `wall` - how close players must be to see the wall, how big it is, and whether it shows through terrain.
  - `push-back` - `knockback` (bounce back) or `teleport`, and how strongly/far.
  - `notification` - `title`, `actionbar`, `popup`, `tip`, `chat`, `toast` or `none`, plus a cooldown.
  - `sound` - any sound name, e.g. `random.border` (from the pack) or vanilla ones like `note.bass`.
  - `messages` - every player-facing message, with placeholders like `{size}` and `{time}`.
  - `performance` - how often outside players are checked and how often changes are saved.

Wall blocks can be any block name (`glass`, `barrier`, `red_wool`, `water`...). The colour applies to
colourable blocks such as glass, wool and concrete, and is ignored for others.

### Upgrading from 0.0.x
Your old `config.yml` is upgraded automatically on the first start and kept as `config.v1.yml`. Your border is
moved into `borders.yml` with the same size, world and wall. It stays centred on X 0, Z 0, which is where 0.0.x
actually enforced it; use `/border center` to move it (for example to the world spawn).

The old `/bordersettings` (`/bds`) and `/bordersettingsview` (`/bdsv`) commands are replaced by `/border`.

## 🔗 API
Get the border manager with `Main::getInstance()->getBorderManager()`. Changes made through the API are applied
straight away (walls redrawn, players moved inside) and saved automatically.

```php
use Britt\Border\Border;
use Britt\Main;

$manager = Main::getInstance()->getBorderManager();

// Find a border
$border = $manager->getBorder($world);          // a World or a world folder name; null if it has none
$manager->getBorders();                         // every border, keyed by world folder name
$manager->isInsideBorder($player->getPosition()); // true if allowed to be there

// Create / remove
$border = $manager->createBorder("UHC-World", radius: 500); // centred on the world spawn
$manager->removeBorder("UHC-World");

// Change a border
$border->setRadius(250);
$border->setCenter(0, 0);
$border->setEnabled(false);
$border->setWallBlock("stained_glass", "lime");
$border->resizeTo(25, 10 * 60 * 20);            // shrink to radius 25 over 10 minutes (in ticks)
$border->cancelResize();

// Several changes at once, applied as one (players aren't pushed around by the in-between state)
$border->update(function(Border $border) : void{
	$border->setCenter(200, 0);
	$border->setRadius(50);
});

// Read a border
$border->getRadius();                           // also getSize() = 2 * radius + 1
$border->getCenterX(); $border->getCenterZ();
$border->getMinX(); $border->getMaxX();         // last playable block columns (also Z)
$border->isResizing(); $border->getTargetRadius(); $border->getResizeTicksRemaining();
$border->contains($position);                   // ignores Y
$border->getDistanceToEdge($position);          // positive inside, negative outside
$border->clampXZ($x, $z, 2.0);                  // nearest point at least 2 blocks inside
$border->getAxisAlignedBB();
```

### Events
| Event | When |
|:--|:--|
| `Britt\Event\BorderChangeEvent` | After a border is created, changed (including each step of a timed resize) or removed. `getType()` returns `CREATED`, `UPDATED` or `REMOVED`. Handy for scoreboards and boss bars. |
| `Britt\Event\BorderPushBackEvent` | Before a player is pushed back inside a border. Cancel it to let them through. |

```php
public function onPushBack(BorderPushBackEvent $event) : void{
	if($this->isSpectating($event->getPlayer())){
		$event->cancel(); // spectators may leave
	}
}
```

## 🛠 Development
Static analysis and tests run against Axolotl-PM from the `tools` folder:
```sh
cd tools
composer install --ignore-platform-reqs
vendor/bin/phpstan analyze
php -d extension=encoding.so -d extension=morton.so vendor/bin/phpunit
```
The tests need PocketMine-MP's [ext-encoding](https://github.com/pmmp/ext-encoding) and
[ext-morton](https://github.com/pmmp/ext-morton) extensions, plus `yaml`; see `.github/workflows/main.yml`.

### 📜 Changelog
See [CHANGELOG.md](CHANGELOG.md).

### 💬 Support
You can get updates and help on my [Discord Server](https://discord.gg/Ce5VKPAR4G).
If you find a problem, please open an issue.
