# World Border | PM5
<p align="center">
	<a href="https://github.com/HydroGames-dev/Border-PM5">
	<img src="assets/icon.png?raw=true"/></a><br>
	A fast, customisable world border for <a href="https://github.com/axolotl-pm/PocketMine-MP">Axolotl-PM</a> and PocketMine-MP 5.
</p>

## 🗳 Features
- **One border per world**, **square or round**, each with its own size, centre and wall.
- **Glowing wall**: soft "glare" particles in the wall's colour shimmer along the edge, plus an optional client-side
  block wall. Only nearby players see it and the real world is never changed.
- **Smooth push-back**: players bounce back from the edge (or are teleported back, if you prefer), with a title, sound and cooldown.
- **Edge protection**: no building, breaking or using blocks outside the border, and no ender pearls, chorus fruit or
  teleports past it. Players respawn inside.
- **Vanilla-style damage** (optional): players left outside a shrinking border get hurt until they walk back in.
- **Shrink schedules** for UHC and battle royale games: plan the shrinks once, start them with `/border start`,
  and players get countdown warnings in chat.
- **Boss bar** with the border's size and a live countdown, and an **action bar** telling players how far the edge is.
- **Chunk pre-generation** (`/border pregen`) so nobody lags exploring new land.
- **Timed resizes**: shrink or grow a border over time, with chat announcements.
- **In-game menus** (`/border`) for everything, plus full console commands.
- **Translatable**: every message is in `lang/en.yml`, and players can see their own game language.
- **Bundled resource pack** (sound and particles) that is added to the server automatically.
- **API and events** for other plugins (scoreboards, minigames...).
- Upgrades settings from older versions automatically.

## 📋 Requirements
- [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) 5.51 or newer (Minecraft: Bedrock Edition 1.26.60)
- or PocketMine-MP 5.33 or newer

## 🔌 Installation
1. Put `Border-PM5.phar` in your server's `plugins` folder.
2. Start the server. A border is created around the spawn of your default world.
3. Join and run `/border` to change it.

The **Border-PM5** resource pack (border sound and glowing particles) is added to the server automatically. It
replaces the old BorderSound pack if you installed that one yourself. If you'd rather install it yourself, copy
`resources/BorderPack.zip` into `resource_packs/`, add it to `resource_packs.yml` and set
`resource-pack.auto-register: false` in the config. Players who decline resource packs don't see the particles;
set `wall.style: blocks` or `both` so they still see a wall.

## 🚀 Test server in one command
`setup.sh` (Linux and macOS) and `setup.cmd` (Windows) set up a local Axolotl-PM server with the plugin and start it.
They download PocketMine-MP's PHP binary and the latest Axolotl-PM, build `Border-PM5.phar` from the source and put
it in the server's `plugins` folder. Everything goes in the `.server` folder, so nothing is installed system-wide.

```sh
git clone https://github.com/HydroGames-dev/Border-PM5.git
cd Border-PM5
./setup.sh
```
On Windows, download the repository (or clone it) and double-click `setup.cmd`, or run it from a terminal.

Then join with Minecraft: Bedrock Edition at `localhost`, port `19132`. Type `op <your name>` in the server console to
use `/border` in-game, and `stop` to stop the server. Run the script again after changing the code: it rebuilds the
plugin and starts the server again, reusing what it downloaded.

| setup.sh | setup.cmd | |
|---|---|---|
| `--no-start` | `-NoStart` | Install and build only, don't start the server. |
| `--update` | `-Update` | Download the latest Axolotl-PM and PHP binary again. |
| `--dev` | `-Dev` | Also install Composer and the development tools, then run PHPStan and PHPUnit. |
| `--test` | | Run the smoke test instead of an interactive server: start it, run `/border` commands and check the output. |
| `--php-version 8.3` | `-PhpVersion 8.3` | PHP version to download (default 8.4). |
| `--php <path>` | `-Php <path>` | Use your own PHP binary (it needs PocketMine-MP's extensions). |
| `--dir <path>` | `-Dir <path>` | Install the server somewhere else. |

`setup.sh` needs `curl` and `tar`. On Windows, PHP needs the
[Microsoft Visual C++ Redistributable](https://aka.ms/vs/17/release/vc_redist.x64.exe); the script tells you if it's missing.

## ⌨️ Commands
`/border` can also be used as `/bd` or `/worldborder`. `[world]` defaults to the world you are in
(the default world from the console).

| Command | Description | Permission |
|:--|:--|:--|
| `/border` | Open the border menu | `border.view` |
| `/border info [world]` | Show a border's details | `border.view` |
| `/border list` | List every border | `border.view` |
| `/border create [world] [radius] [square\|circle]` | Add a border, centred on the world spawn | `border.admin` |
| `/border edit [world]` | Edit a border in a menu | `border.admin` |
| `/border radius <radius> [world]` | Change the size right away | `border.admin` |
| `/border resize <radius> <time> [world]` | Shrink or grow over time, e.g. `/border resize 25 5m` | `border.admin` |
| `/border stop [world]` | Stop a timed resize and the shrink schedule | `border.admin` |
| `/border center [<x> <z>] [world]` | Move the centre (no coordinates: your position) | `border.admin` |
| `/border shape <square\|circle> [world]` | Make a border square or round | `border.admin` |
| `/border wall <block> [colour] [world]` | Change the wall, e.g. `/border wall stained_glass blue` | `border.admin` |
| `/border toggle [world]` | Enable or disable a border (also `enable` / `disable`) | `border.admin` |
| `/border schedule [world]` | Show the shrink schedule | `border.admin` |
| `/border schedule add <wait> <radius> <time> [world]` | Add a step: wait, then shrink, e.g. `/border schedule add 20m 250 5m` | `border.admin` |
| `/border schedule remove <number> [world]` | Remove a step | `border.admin` |
| `/border schedule clear [world]` | Remove every step | `border.admin` |
| `/border start [world]` | Start the shrink schedule from step 1 | `border.admin` |
| `/border pregen [world]` | Generate all the land inside a border | `border.admin` |
| `/border pregen stop [world]` | Stop pre-generating | `border.admin` |
| `/border tp [world]` | Teleport to a border's centre | `border.admin` |
| `/border delete <world>` | Remove a border | `border.admin` |
| `/border reload` | Reload `config.yml`, `borders.yml` and the language files | `border.admin` |

### Shrink schedules
A schedule is a list of steps. Each step waits, then shrinks (or grows) the border over some time. A wait starts
when the schedule starts or the previous shrink has finished. For example, for a UHC game:
```
/border radius 1000
/border schedule add 20m 500 10m
/border schedule add 10m 100 5m
/border schedule add 5m 25 2m
/border start
```
The boss bar counts down to each shrink, and players are warned in chat (by default 5 minutes, 1 minute, 30 and
10 seconds, and every second from 5). The schedule carries on after a restart. `/border stop` ends it.

## 🔐 Permissions
| Permission | Default | Description |
|:--|:--|:--|
| `border.view` | op | View borders with `/border` |
| `border.admin` | op | Create, change and delete borders |
| `border.bypass` | nobody | Cross every border freely (the wall is not shown either) |
| `border.bypass.<world>` | nobody | The same, for one world only, e.g. `border.bypass.lobby` |

## ⚙️ Configuration
**Sizes:** the *radius* is the number of blocks from the centre to each edge, so a radius of `50` makes a
`101 x 101` block play area.

- `borders.yml` stores the borders. It's easiest to manage them in-game, but you can edit the file and run `/border reload`
  (straight away: changes made in-game are saved over the file):
  ```yaml
  world:
    enabled: true
    shape: square        # or circle
    center-x: 0
    center-z: 0
    radius: 50
    wall-block: stained_glass
    wall-color: red
    schedule:            # optional shrink schedule
      - wait: 20m
        radius: 25
        time: 5m
  ```
  A border that is being resized also has `resize-to` (the target radius) and `resize-ticks` (time left, 20 per second),
  and a running schedule has `schedule-step` and `schedule-wait-ticks`, so they carry on after a restart.
- `config.yml` holds the settings, each explained in the file:
  - `language` / `player-language` - which file in the `lang` folder to use.
  - `defaults` - radius, shape and wall used for new borders.
  - `wall` - `blocks`, `particles`, `both` or `none`; how close players must be to see it, how big it is, whether
    blocks show through terrain, and the particle effect.
  - `push-back` - `knockback` (bounce back) or `teleport`, and how strongly/far.
  - `outside` - `teleport` players left outside back in, or `damage` them like vanilla Minecraft.
  - `protection` - stop building and teleporting outside the border.
  - `notification` - `title`, `actionbar`, `popup`, `tip`, `chat`, `toast` or `none`, plus a cooldown.
  - `sound` - any sound name, e.g. `random.border` (from the pack) or vanilla ones like `note.bass`.
  - `boss-bar` / `distance-warning` - the boss bar countdown and the "border is X blocks away" message.
  - `schedule` - when players are warned before a scheduled shrink.
  - `pregen` - how fast to pre-generate, and how far past the border.
  - `performance` - how often outside players are checked and how often changes are saved.
- `lang/en.yml` holds every message and menu text, with placeholders like `{size}` and `{time}`. To translate the
  plugin, copy it to for example `lang/de.yml`; missing messages fall back to English. Leave an announcement
  empty (`""`) to turn it off.

Wall blocks can be any block name (`glass`, `barrier`, `red_wool`, `water`...). The colour applies to
colourable blocks such as glass, wool and concrete, and is ignored for others. The glowing particles always use the
wall colour (red when it is `none`).

**Round borders** are circles as wide as the square would be: a radius of `50` is 101 blocks across.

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
use Britt\Border\BorderShape;
use Britt\Border\ScheduleStep;
use Britt\Main;

$manager = Main::getInstance()->getBorderManager();

// Find a border
$border = $manager->getBorder($world);          // a World or a world folder name; null if it has none
$manager->getBorders();                         // every border, keyed by world folder name
$manager->isInsideBorder($player->getPosition()); // true if allowed to be there

// Create / remove
$border = $manager->createBorder("UHC-World", radius: 500, shape: BorderShape::CIRCLE); // centred on the world spawn
$manager->removeBorder("UHC-World");

// Change a border
$border->setRadius(250);
$border->setCenter(0, 0);
$border->setEnabled(false);
$border->setWallBlock("stained_glass", "lime");
$border->setShape(BorderShape::CIRCLE);
$border->resizeTo(25, 10 * 60 * 20);            // shrink to radius 25 over 10 minutes (in ticks)
$border->cancelResize();

// Shrink schedule (times in ticks)
$border->setSchedule([
	new ScheduleStep(waitTicks: 20 * 60 * 20, radius: 250, durationTicks: 5 * 60 * 20),
	new ScheduleStep(waitTicks: 10 * 60 * 20, radius: 50, durationTicks: 3 * 60 * 20),
]);
$border->startSchedule();
$border->getTicksUntilNextStep();               // null while shrinking or when not running
$border->stopSchedule();

// Pre-generate the land inside
Main::getInstance()->getPregenerator()->start($border, $world, null);

// Several changes at once, applied as one (players aren't pushed around by the in-between state)
$border->update(function(Border $border) : void{
	$border->setCenter(200, 0);
	$border->setRadius(50);
});

// Read a border
$border->getRadius();                           // also getSize() = 2 * radius + 1
$border->getCenterX(); $border->getCenterZ();
$border->getMinX(); $border->getMaxX();         // last playable block columns (also Z; the box around round borders)
$border->getShape(); $border->isRound();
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
| `Britt\Event\BorderDamageEvent` | When a player outside a border is hurt by it (`outside.mode: damage`). An `EntityDamageEvent`: cancel it or change the damage. |

```php
public function onPushBack(BorderPushBackEvent $event) : void{
	if($this->isSpectating($event->getPlayer())){
		$event->cancel(); // spectators may leave
	}
}
```

## 🛠 Development
`./setup.sh --dev --no-start` (or `setup.cmd -Dev -NoStart`) installs everything and runs PHPStan and PHPUnit with
PocketMine-MP's PHP binary, which has all the extensions they need.

Static analysis and tests run against Axolotl-PM from the `tools` folder:
```sh
cd tools
composer install --ignore-platform-reqs
vendor/bin/phpstan analyze
php -d extension=encoding.so -d extension=morton.so vendor/bin/phpunit
```
The tests need PocketMine-MP's [ext-encoding](https://github.com/pmmp/ext-encoding) and
[ext-morton](https://github.com/pmmp/ext-morton) extensions, plus `yaml` and `zip`; see `.github/workflows/main.yml`.

Other tools (run them with the PHP binary of a PocketMine-MP server):
- `php -d phar.readonly=0 tools/build-phar.php` builds `Border-PM5.phar`.
- `php tools/build-pack.php` regenerates the particle effects and texture in `pack/BorderPack` and rebuilds
  `resources/BorderPack.zip`. Edit the pack there, not the zip.
- `tools/smoke-test.sh PocketMine-MP.phar Border-PM5.phar` starts a server with the plugin, runs `/border` commands
  from the console and checks the log (`./setup.sh --test` runs it on the test server).

GitHub Actions runs the setup scripts on Linux, macOS and Windows against the latest Axolotl-PM release, starts the
server with the plugin, and uploads the phar as a build artifact.

### 📜 Changelog
See [CHANGELOG.md](CHANGELOG.md).

### 💬 Support
You can get updates and help on my [Discord Server](https://discord.gg/Ce5VKPAR4G).
If you find a problem, please open an issue.
