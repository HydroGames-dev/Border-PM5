# Changelog

## 1.0.0
Rewrite for [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) 5.51 (Minecraft: Bedrock Edition 1.26.60).
Also runs on PocketMine-MP 5.33 or newer.

### Fixed
- **Crash on Axolotl-PM** when a player hit the border: the border sound used a `PlaySoundPacket::create()` call whose
  parameters changed in Axolotl-PM's protocol. The packet is now built in a way that keeps working across protocol updates.
- **Crash** when the wall block had a colour set but couldn't be coloured (e.g. `bedrock` with `red`).
- **Crash** when the configured world wasn't loaded, or an invalid block name was used.
- The border was always enforced around X 0, Z 0 while the menu showed the world spawn as its centre.
- The wall was drawn in the wrong place, and `getDistanceFromBorder()` was wrong (`getBorderZ()` returned X).
- The wall state was shared between all players, so players near the border reset each other's walls.
- The settings menu always showed the default values instead of the current ones, and saved the teleport radius as a whole number.
- Players could get teleported into blocks or the void; they are now put back on solid ground near their height,
  away from lava, water, fire and cactus.

### Performance
- The wall is only recalculated when a player moves to another block, and only the blocks that changed are sent
  (new ones drawn, old ones restored). Previously every movement re-sent the whole wall and scheduled a separate
  delayed task per movement to clean it up.
- No per-movement config reads, block name parsing or task scheduling.
- Players far from any border cost a few comparisons per block moved.

### Added
- **One-command test server**: `setup.sh` (Linux, macOS) and `setup.cmd` (Windows) download PocketMine-MP's PHP and
  the latest Axolotl-PM, build the plugin, install it and start the server. `--dev` also installs the development
  tools and runs PHPStan and PHPUnit; `--test` runs a smoke test.
- **Round borders**: `shape: circle` (`/border shape circle`, or the menu). Walls, particles, push-back, protection and
  pre-generation all follow the circle.
- **Glowing particle wall**: soft "glare" particles and sparkles in the wall's colour along the edge, from the bundled
  resource pack (16 colours, flat along straight edges and rounder for circles). `wall.style` chooses blocks,
  particles, both or none; any other particle effect can be used too.
- **Edge protection**: players can't place, break or use blocks (or buckets) outside the border, ender pearls,
  chorus fruit and teleports can't take them past it, players arriving from another world are put inside, and
  players respawn inside.
- **Damage mode** (`outside.mode: damage`): players left outside a shrinking border are hurt (ignoring armour) until
  they walk back in, with a buffer, damage per block and minimum damage like vanilla. They get a custom death
  message, and other plugins can change or cancel the damage with `BorderDamageEvent`.
- **Shrink schedules**: `/border schedule add <wait> <radius> <time>`, `remove`, `clear`, `/border start`, and a
  menu. Players are warned in chat before each shrink, and the schedule carries on after a restart.
- **Boss bar** with the size, resize countdown and time to the next scheduled shrink (`boss-bar` in the config),
  and an action bar **distance warning** near the edge.
- **Chunk pre-generation**: `/border pregen [world]` and `/border pregen stop`, or the menu. Generates the land
  inside the border (plus a margin) in a spiral from the centre, a few chunks at a time, unloading finished chunks
  to keep memory low, with progress in the console.
- **Language files**: every message and menu text is in `lang/en.yml`. Add files such as `lang/de.yml` to
  translate the plugin; `player-language` shows players their game's language.
- `border.bypass.<world>` permissions to cross the border of one world only.
- A GitHub Actions job builds `Border-PM5.phar`, starts the latest Axolotl-PM with it and runs `/border` commands.
- One border per world, stored in `borders.yml`.
- `/border` (`/bd`, `/worldborder`) with a menu for players and sub-commands for the console:
  `info`, `list`, `create`, `edit`, `radius`, `resize`, `stop`, `center`, `wall`, `toggle`, `tp`, `delete`, `reload`.
- Menus to view, create, edit, resize, enable/disable, teleport to and delete borders, with input checking
  that keeps what you typed when something is wrong.
- Timed resizes (shrink or grow over time) with configurable chat announcements. They carry on after a restart.
- Knockback push-back (bounce players back) in addition to teleporting. Players are always stopped at the edge first,
  so other plugins that cancel teleports (such as combat loggers) can't let them through.
- The wall is redrawn where the server overwrites it, such as when a player hits or clicks it.
- A broken `config.yml` or `borders.yml` is reported in the console instead of crashing the server, and
  `/border reload` keeps the current settings until the file is fixed. Reloading keeps unsaved changes
  (like resize progress) unless `borders.yml` was edited.
- Notification types: title, action bar, popup, tip, chat, toast or none, with a cooldown.
- Configurable sound, wall size and view distance, and performance settings.
- The Border-PM5 resource pack (sound and particles) is registered automatically, replacing an installed copy of
  the old BorderSound pack.
- `border.view` and `border.bypass` permissions.
- API: `BorderManager`, `Border` (with `update()` to apply several changes at once), `BorderChangeEvent` and
  `BorderPushBackEvent` (see the README).
- Automatic upgrade of 0.0.x `config.yml` files (the old file is kept as `config.v1.yml`).
- PHPStan (max level, strict rules) and PHPUnit tests against Axolotl-PM, run by GitHub Actions.

### Changed
- `/bordersettings` (`/bds`) and `/bordersettingsview` (`/bdsv`) are replaced by `/border`.
- The default wall is red `stained_glass`. Existing configs keep their block.

### Removed
- The 0.0.x API (`Manager`, `PluginUtils`). Use `Main::getInstance()->getBorderManager()` instead:

  | 0.0.x | 1.0.0 |
  |:--|:--|
  | `getManager()->getBorderX()` / `getBorderZ()` | `getBorder($world)->getCenterX()` / `getCenterZ()` |
  | `getManager()->getBorderSize()` | `getBorder($world)->getRadius()` or `getSize()` |
  | `getManager()->getBorderWorld()` | `getBorder($world)->getWorld()` |
  | `getManager()->setBorderSize($size)` / `updateBorder($size, $world)` | `getBorder($world)->setRadius($size)` |
  | `getManager()->isInsideBorder($pos)` / `isOutsideBorder($pos)` | `getBorderManager()->isInsideBorder($pos)` or `$border->contains($pos)` |
  | `getManager()->getDistanceFromBorder($pos)` | `$border->getDistanceToEdge($pos)` |
  | `getManager()->createBorderAABB()` | `$border->getAxisAlignedBB()` |
  | `getUtils()->getBorderBlockName()` | `$border->getWallBlockName()` / `getWallBlock()` |

## 0.0.2
- World support.

## 0.0.1
- Initial release.
