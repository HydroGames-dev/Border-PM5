# World Border

A PocketMine-MP Plugin made in PM5 
Makes a World Border like seen in Java UHC Plugins & etc But in Minecraft: Bedrock Edition using PocketMine Software.

## This is not completed to 100%!

This project is still in progress, if you want to contribute my project, make a pull request!

You can get any updates or progress on my [Discord Server](https://discord.gg/Ce5VKPAR4G).

If you have any problems please open a issue or DM me or join my discord server for support.

## Changelogs

- 0.0.1: Initial commit for GitHub repo.

### Download & Installation

- Check the [Source code](https://github.com/HydroGames-dev/UHCBorder-PM5) from github.
- Put the plugin in ``Server/plugins`` Folder
- and put the resource pack in ``Server/resource_packs`` folder after editing `resource_packs.yml`.
- and restart server and edit config.yml to your liking or use the ingame command /bds to edit & /bdsv to view the settings.

### Soft Dependencies
- None

##### Resources

* [Resource Pack](https://cdn.discordapp.com/attachments/1146843733703282799/1229147671667806369/BorderSound.zip?ex=662e9ff9&is=661c2af9&hm=2dfdcd1e87f469ea8a9f2fd161da92b02708dbaf26e0f6ae5765a0a3efcf307c&)    
> put this pack in ``Server/resource_packs`` and edit `resource_packs.yml` and name it `BorderSound.zip`
use the sound name `random.border` if you are using `PlaySoundPacket`.

### Todo
- Fix the Distance from border.
- Add more configuration via commands or `config.yml`
- Implement Liquid Support (Lava/Water Wall)
- Add Better Teleport Sound (Aka when you get denined from bypassing border)
- Implement Floating Text (Particle) for message replacing title message.
- Add more funny block support (signs??, Half Blocks etc)
- Implement API for UHC (updating border or setting via other plugin or smt)
- Implement permissions
- Implement API for Text type stuff (Bossbar, Scoreboard etc)
- Fix the Lag when dealing with removal (perhaps delaying the task a bit more so it does not lag out the player? since its client side mostly)

##### API Stuff

- `Main::getInstance()->getUtils->sendWallBlockSound(Player)`
> use this to send the custom sound to the player
- `Main::getInstance()->getManager()->getBorderX()`
- `Main::getInstance()->getManager()->getBorderY()`
- `Main::getInstance()->getManager()->getBorderZ()`
- `Main::getInstance()->getManager()->getBorderSize()`
- `Main::getInstance()->getManager()->getBorderWorld()`
- `Main::getInstance()->getUtils()->getBorderBlockName()`
- `Main::getInstance()->getUtils()->hasBorderBlockData()`
- `Main::getInstance()->getManager()->getBorderTeleportRadius()`
- `Main::getInstance()->getManager()->createBorderAABB()`
- `Main::getInstance()->getManager()->setBorderSize(int $size)`
- `Main::getInstance()->getManager()->updateBorder(int $size, World $world)`
- `Main::getInstance()->getManager()->isInsideBorder(Position $pos)`
> (use `Player->getPosition()`)
- `Main::getInstance()->getManager()->isOutsideBorder(Position $pos)`
- `Main::getInstance()->getManager()->getDistanceFromBorder(Position $pos)`
- `Main::getInstance()->getManager()->checkPosition(Position $pos)`
> does the teleportion if player goes outside the border range (so they cant bypass aka go beyond the border)
- `Main::getInstance()->getManager()->checkBorderWall(Player $player)`
> check if player is near the border and send the border wall.