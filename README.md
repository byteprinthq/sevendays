# 7 Days to Die

Everything a 7 Days to Die server needs, on one page: every setting as a form, players, bans and administrators, saved games with a way back, new random
worlds, mods, and restarts that stay clear of the blood moon.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of a 7 Days to Die server: players, day and time in the game, the next blood moon and what needs attention](art/page.webp)

This is not an official tool. It has nothing to do with The Fun Pimps, the makers of the game.

## What you get

A page "7 Days to Die" on every server that runs the game:

- **Overview.** Running or not, who is on, day and time in the game, days until the next blood moon, version, world, and in sentences what deserves a
  look: a remote console open to the internet, the creative menu left on, a mod that needs EasyAntiCheat off, a setting that waits for the next start.
- **Settings.** `serverconfig.xml` as a form, in groups, with a search, limits and plain explanations. You see every change before it is written, and the
  file before it can come back. Settings that begin another game are marked.
- **Players.** Who is on and who was here before. Message, kick with a reason, ban with an end, whitelist, administrators with a level, teleport and
  give items.
- **Worlds.** Saved games and random worlds with their size. Copy, download, choose another one, delete with a way back, and a new game on a new random
  world from a seed and a size.
- **Mods.** Name, version and author from `ModInfo.xml`, in both shapes that file has. Install from a zip or from an address, switch, delete with a way
  back. The page says when a mod names another version of the game, and when it holds a program (`.dll`) that usually needs EasyAntiCheat off.
- **Blood moon.** When the next one comes, restarts at fixed times that never fall into that night, and a reminder for the players on the day.

A setting that comes with a new version of the game appears by itself, under its own name: the list is read from your own file.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

The server, the people and the mods in the pictures are made up.

### See how the server is doing

Who is on, day and time in the game, and how long until the next blood moon. Below, in sentences, what deserves a look, with a button that leads there.

![Overview with players, time in the game, the next blood moon and quick actions](art/page.webp)

### Change the settings

Every line of your `serverconfig.xml`, in groups and with a search. You see the limits, the usual value and, where the name does not say it all, an
explanation.

![Settings as a form, with limits, usual values and explanations](art/settings.webp)

### See every change before it is written

What was and what will be, side by side. Then choose: restart now with a warning, or let it count from the next start.

![Dialog listing each changed setting with its new and its old value](art/changes.webp)

### Look after the players

Who is on, with level, health and ping. Send a message, kick, ban with an end, teleport or give an item; below are administrators, the whitelist and bans.

![Players online with their actions, and the list of administrators](art/players.webp)

### Keep saved games apart

Every saved game with its world and size, the random worlds, and copies you can put back or take home. What you delete becomes a copy too.

![Saved games, random worlds and copies](art/worlds.webp)

### Begin a new game

On a new random world from a seed and a size, or on a world that is there. The game of now stays and can be chosen again.

![Dialog for a new game with its name, a seed and the size of the world](art/fresh.webp)

### Add and switch mods

Name, version and author come from the mod itself. The page says when a mod was made for another version of the game.

![Mods with switches, one of them made for another version, and an archive that has arrived](art/mods.webp)

### Restart, but never during a blood moon

Fixed times with a warning and a copy of the world. A restart that would fall into the night of the horde waits until morning.

![The next blood moon and planned restarts with times, days and warnings](art/moon.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## Install

    blx install https://github.com/bloxent/sevendays

You need Pterodactyl v2 and [blx](https://github.com/bloxent/bloxent). Without blx: take the `.blx` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

The page shows itself where the start command names the program or `serverconfig.xml`, where the egg is named after the game, or where the egg carries the
number of the program at Steam (294420). If yours is none of these, name your eggs in the settings of the extension.

## How the page talks to the game

Through the console of the panel, as you would by hand: it sends a command and reads what the game writes. The usual egg passes that on to the game's own
remote console (Telnet) inside the server. No port is opened and no password is asked for. If the console of your panel takes no commands, for example
because Telnet was switched off, everything that needs the running game stops working here too; settings, worlds, mods and the lists while the server is off
still work.

Each question is a few lines in the console. The overview asks at most once in 45 seconds however many people look, and only while somebody looks. The
reminder on the day of the blood moon asks for the time every five minutes, and only when you switch it on.

Where the page does not understand an answer it shows you what the game wrote.

Settings can be written at any time and count from the next start. A new file is written beside the old one, read again and only then moved into place: a
full disk leaves the old one whole. If somebody else changed the file meanwhile, nothing is written and you are told.

## Outside calls

None by itself. When you install a mod from an address, the panel looks at that address and the machine of the server fetches the file. Only https, only
hosts the owner of the panel named, each step of a redirect checked the same way, never an address inside a private network.

## Settings

Admin, Extensions, 7 Days to Die:

| Setting | At the start | |
| --- | --- | --- |
| Eggs of the game | empty | Empty: recognised by themselves |
| Hosts mods may be fetched from | GitHub and its stores | Empty: only uploads |
| Safety copies kept | 10 | Copies made before restarts. Those made by hand and deleted games are never cleared away |

## Rights

| Right | |
| --- | --- |
| `ext.sevendays.view` | See the page, the overview and the plans |
| `ext.sevendays.settings` | See and change the settings |
| `ext.sevendays.players` | See players, write to them, kick, ban, whitelist |
| `ext.sevendays.admins` | Name administrators of the game and take their rights away |
| `ext.sevendays.cheats` | Teleport players and give them items |
| `ext.sevendays.worlds` | Copy, download, put back, choose, begin and delete games and worlds |
| `ext.sevendays.mods` | Add, switch and delete mods. They can do anything the server can do |
| `ext.sevendays.restart` | Restart, save, planned restarts, the reminder |

All are off for helpers until you give them. On top of these a person needs the rights of the panel for what is touched: files, console, power, and startup
where the start command decides a setting. A planned restart checks all of them again before it does anything,
and the reminder switches itself off when the person who switched it on may no longer do so.

## With Plans and Zrzur Bot

`plans.json`: limits for the number of copies made by hand, and whether mods may be added. Without Plans, no limits.

With the extension Zrzur Bot, people can hear when a restart is coming or did not happen.

## What this page does not do

- **Reset single areas of the map.** The files of the areas are the makers' own, and we do not know them well enough to promise that nothing breaks.
- **Take in a world from elsewhere.** Upload it with the file manager into `Saves` or `GeneratedWorlds`; the page then lists it.
- **Stop a server that will not stop.** After ten minutes it gives up and says so. It never kills the game, so that the saved game stays whole.
- **Know the exact night when `BloodMoonRange` is not 0.** Then only the game knows it. Planned restarts then avoid every night.

## Limits, said openly

**This version was not tried with the real game.** It was tried on a real panel and a real node with a pretended game (`tests/game.py`), which answers the way
guides and logs of others show it.

What we took from such sources and could not confirm ourselves, so it may differ in your version:

- The commands and the shape of their answers: `lp`, `gettime`, `version`, `say`, `saveworld`, `shutdown`, `kick`, `ban`, `whitelist`, `admin`. The page
  asks the game with `help` whether it has `sayplayer` or `pm`, `teleportplayer` and `give` before it uses them.
- The folders: `.local/share/7DaysToDie` with `Saves`, `GeneratedWorlds` and `Mods`, `Data/Worlds` for the worlds that come with the game. `UserDataFolder`
  and `SaveGameFolder` are followed where they are set.
- The shape of `serveradmin.xml` and of `players.xml`.
- That the horde comes at 22:00 and leaves when the sun rises, worked out from `DayLightLength`.
- The usual values shown beside the settings, and the words for the choices.
- That the whole saved game is on the disk a moment after `saveworld`. A copy is only kept if no file changed while it was made.

Newer versions of the game may move some rules out of `serverconfig.xml`. The page shows only what your file holds.

Fetching from an address was tried with a real file of 124 MB from a release at GitHub. The archives GitHub packs itself ("Source code") name no size, and the
node does not fetch those; the page says so.

Also not tried: real players, crossplay, the Windows program, very large worlds, mods from the real world.

## Remove it

    blx remove sevendays

Removing it clears its tables in the panel's database: planned restarts and the list of past work. If you switched it off first, they stay, for the next time
you install it.

The game, its settings and mods stay as they are. The folder `.sevendays` in the server's files stays too, with copies, earlier settings, and the mods you
switched off or deleted. Delete it when you no longer need them.

## Tests

    bash tests/run.sh <panel>        words, units, then every route on a real panel and node with a pretended game

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com/), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
