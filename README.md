# World Border | PM5
<p align="center">
	<a href="https://github.com/HydroGames-dev/Border-PM5">
    <img src="assets/icon.png?raw=true"/></a><br>
	An extremely customizable World Border Plugin made for Pocketmine Software via PM5.
</p>

## 🗳 Features
- Customisable messages and border wall.
- Particle & Block displaying support.
- Multiple World support.
- Multiple Border per support.
- API Friendly.

### ⚙️ Plugin Development [**Beta**]
This project is still in beta / requires large scale testing, if you want to contribute my project, contact me!<br>
You can get any updates or progress on my [Discord Server](https://discord.gg/Ce5VKPAR4G).<br>
If you have any problems please open a issue or DM me or join my discord server for support.

### 📜 Changelogs

- 0.0.1: Initial commit for GitHub repo.
- 0.0.2: Particle Support.
- 0.0.3: Multi World/Border System.
- 0.0.4: addded more customizations.

#### 📁 Resources

> [Resource Pack](https://cdn.discordapp.com/attachments/1146843733703282799/1229147671667806369/BorderSound.zip?ex=662e9ff9&is=661c2af9&hm=2dfdcd1e87f469ea8a9f2fd161da92b02708dbaf26e0f6ae5765a0a3efcf307c&)    
Put this pack in ``Server/resource_packs`` and edit `resource_packs.yml` and name it `BorderSound.zip`
use the sound name `random.border` if you are using `PlaySoundPacket`.

#### 🔌 Installation

- Put the `WorldBorder.phar` plugin in ``ServerDir/plugins`` Folder
- and put the resource pack in ``ServerDir/resource_packs`` folder after editing `resource_packs.yml`.
- and restart server and edit config.yml to your liking or use the ingame command `/bd edit` to edit & `/bd view` to view the settings.

#### ⌨️ Commands

|     Command      |             Description              |           Permission           |
|:----------------:|:------------------------------------:|:------------------------------:|
| /border view |         View current border settings.          | `border.admin` |
| /border edit |        Edit the border settings.       | `border.admin` |
| /border create |         create a new border.          | `border.admin` |
| /border remove |         remove a border from world.          | `border.admin` |
| /border shrink |         make the border shrink as timer goes down.          | `border.admin` |

#### 🔗 API Methods

> `Main::getInstance()->getManager()->getBorderX()`

> `Main::getInstance()->getManager()->getBorderY()`

> `Main::getInstance()->getManager()->getBorderZ()`

> `Main::getInstance()->getManager()->getBorderSize()`

> `Main::getInstance()->getManager()->getBorderWorld()`

> `Main::getInstance()->getUtils()->getBorderBlockName()`

> `Main::getInstance()->getUtils()->hasBorderBlockData()`

> `Main::getInstance()->getManager()->getBorderTeleportRadius()`

> `Main::getInstance()->getManager()->createBorderAABB()`

> `Main::getInstance()->getManager()->setBorderSize(int $size)`

> `Main::getInstance()->getManager()->updateBorder(int $size, World $world)`

> `Main::getInstance()->getManager()->isInsideBorder(Position $pos)`
- (use `Player->getPosition()`)
> `Main::getInstance()->getManager()->isOutsideBorder(Position $pos)`

> `Main::getInstance()->getManager()->getDistanceFromBorder(Position $pos)`

> `Main::getInstance()->getManager()->checkPosition(Position $pos)`
- does the teleportion if player goes outside the border range, so they cant bypass aka go beyond the border.

> `Main::getInstance()->getManager()->checkBorderWall(Player $player)`
- check if player is near the border and send the border wall.

> `Main::getInstance()->getUtils->sendWallBlockSound(Player)`
- use this to send the custom sound to the player.