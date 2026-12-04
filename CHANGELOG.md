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
- Configurable sound, messages (with placeholders), wall size and view distance, and performance settings.
- The BorderSound resource pack is registered automatically.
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
